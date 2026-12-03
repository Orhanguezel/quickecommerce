<?php

namespace App\Services\AssistantMcp;

use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

final class OAuth
{
    public const DAYS = [7, 30, 90];

    public function __construct(private ConnectionStore $store) {}

    public static function issuer(): string
    {
        return config('assistant_mcp.issuer');
    }

    public static function resource(): string
    {
        return self::issuer().'/api/mcp';
    }

    public static function metadata(): string
    {
        return self::issuer().'/.well-known/oauth-protected-resource/api/mcp';
    }

    public static function provider(string $redirect): ?string
    {
        return match (true) {
            preg_match('~^https://chatgpt\.com/(?:connector_platform_oauth_redirect|connector/oauth/[A-Za-z0-9_-]{1,128})$~D', $redirect) === 1 => 'ChatGPT',
            in_array($redirect, ['https://claude.ai/api/mcp/auth_callback', 'https://claude.com/api/mcp/auth_callback'], true) => 'Claude',
            default => null,
        };
    }

    public function register(array $redirects): string
    {
        $encrypted = Crypt::encryptString(json_encode($redirects, JSON_THROW_ON_ERROR));

        return 'sportoc_'.rtrim(strtr($encrypted, '+/', '-_'), '=');
    }

    private function redirects(string $clientId): array
    {
        try {
            $encrypted = strtr(substr($clientId, strlen('sportoc_')), '-_', '+/');

            return json_decode(Crypt::decryptString($encrypted), true, 16, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return [];
        }
    }

    public function begin(array $data): ?array
    {
        if (! in_array($data['redirect_uri'], $this->redirects($data['client_id']), true)) {
            return null;
        }

        return $this->store->write(function (array &$state) use ($data): array {
            abort_if(count($state['requests']) >= 2000, 429);
            $id = ConnectionStore::secret();
            $browser = ConnectionStore::secret();
            $state['requests'][hash('sha256', $id)] = $data + [
                'browser_hash' => hash('sha256', $browser), 'expires_at' => now()->addMinutes(15)->timestamp,
            ];

            return [$id, $browser];
        });
    }

    public static function cookie(string $id): string
    {
        return '__Host-sporto_mcp_'.substr($id, 0, 18);
    }

    public function pending(string $id, string $browser): ?array
    {
        return $this->store->read(fn (array $state) => $this->findPending($state, $id, $browser));
    }

    public function scopePreference(array $request, User $user): array
    {
        $row = $this->store->read(fn (array $state) => $this->pendingScopeChange($state, $user->id, $request['client_id']));
        if (! $row || ($row['store_id'] !== null && ! Access::canSelectStore($user))) {
            return [];
        }

        return [
            'preferred_scopes' => array_values(array_intersect(
                $row['requested_scopes'], $request['scopes'], Access::scopes(Access::connectionOwner($row), $row['store_id']),
            )),
            'preferred_store_id' => $row['store_id'],
        ];
    }

    public function decide(string $id, string $browser, User $user, bool $allow, array $scopes, int $days, ?int $storeId): ?string
    {
        return $this->store->write(function (array &$state) use ($id, $browser, $user, $allow, $scopes, $days, $storeId): ?string {
            $request = $this->findPending($state, $id, $browser);
            if (! $request) {
                return null;
            }
            unset($state['requests'][hash('sha256', $id)]);
            $callback = ['iss' => self::issuer()];
            if (($request['state'] ?? '') !== '') {
                $callback['state'] = $request['state'];
            }
            if ($allow) {
                $code = ConnectionStore::secret();
                $state['codes'][hash('sha256', $code)] = [
                    'redirect' => $request['redirect_uri'], 'client' => $request['client_id'],
                    'challenge' => $request['code_challenge'], 'user_id' => $user->id,
                    'user_stamp' => Access::userStamp($user), 'scopes' => $scopes,
                    'store_id' => $storeId, 'days' => $days, 'expires_at' => now()->addMinutes(2)->timestamp,
                ];
                $callback['code'] = $code;
            } else {
                $callback['error'] = 'access_denied';
            }

            return $request['redirect_uri'].'?'.http_build_query($callback, '', '&', PHP_QUERY_RFC3986);
        });
    }

    public function exchange(array $data): ?array
    {
        return $this->store->write(function (array &$state) use ($data): ?array {
            if ($data['grant_type'] === 'refresh_token') {
                return $this->refresh($state, $data);
            }
            $key = hash('sha256', $data['code']);
            $code = $state['codes'][$key] ?? null;
            $challenge = rtrim(strtr(base64_encode(hash('sha256', $data['code_verifier'], true)), '+/', '-_'), '=');
            if (! $code || $code['client'] !== $data['client_id'] || $code['redirect'] !== $data['redirect_uri']
                || ! hash_equals($code['challenge'], $challenge)) {
                return null;
            }
            unset($state['codes'][$key]);
            $expiry = now()->addDays($code['days']);
            $connection = [
                'id' => (string) Str::uuid(), 'client_id' => $code['client'], 'provider' => self::provider($code['redirect']),
                'user_id' => $code['user_id'], 'user_stamp' => $code['user_stamp'], 'store_id' => $code['store_id'],
                'scopes' => $code['scopes'], 'created_at' => now()->timestamp, 'expires_at' => $expiry->timestamp,
                'retain_until' => $expiry->copy()->addDays(30)->timestamp, 'revoked_at' => null, 'last_used_at' => null,
                'requests' => 0,
            ];
            $allowed = Access::forConnection($connection);
            if (! $allowed) {
                return null;
            }
            $connection['scopes'] = $allowed;
            $connection['approved_scopes'] = $allowed;
            $previous = $this->pendingScopeChange($state, $connection['user_id'], $connection['client_id'], $connection);
            if ($previous) {
                $id = $previous['id'];
                $connection = array_replace($connection, array_intersect_key($previous, array_flip(['id', 'created_at', 'last_used_at', 'requests'])));
                $connection['scope_updated_at'] = now()->timestamp;
                foreach (['access', 'refresh'] as $type) {
                    $state[$type] = array_filter($state[$type], fn (array $entry) => $entry['connection'] !== $id);
                }
            }
            $state['connections'][$connection['id']] = $connection;

            return $this->issue($state, $connection, $allowed);
        });
    }

    public function authenticate(?string $token): ?array
    {
        if (! $token || ! preg_match('/^sporto_access_[A-Za-z0-9_-]{43}$/D', $token)) {
            return null;
        }
        $connection = $this->store->read(function (array $state) use ($token): ?array {
            $access = $state['access'][hash('sha256', $token)] ?? null;

            $row = $access && $access['expires_at'] > now()->timestamp
                ? ($state['connections'][$access['connection']] ?? null)
                : null;
            if ($row) {
                $row['scopes'] = array_values(array_intersect($row['scopes'], $access['scopes'] ?? $row['approved_scopes'] ?? $row['scopes']));
            }

            return $row;
        });
        if (! $connection) {
            return null;
        }
        $effective = Access::effective($connection);

        return $effective['scopes'] ? array_replace($connection, $effective) : null;
    }

    private function findPending(array $state, string $id, string $browser): ?array
    {
        $record = $state['requests'][hash('sha256', $id)] ?? null;

        return $record && $record['expires_at'] > now()->timestamp
            && $browser !== '' && hash_equals($record['browser_hash'], hash('sha256', $browser))
            ? $record : null;
    }

    private function pendingScopeChange(array $state, int $userId, string $clientId, ?array $replacement = null): ?array
    {
        $rows = array_filter($state['connections'], fn (array $row) => $row['user_id'] === $userId
            && $row['client_id'] === $clientId && ! $row['revoked_at'] && $row['expires_at'] > now()->timestamp
            && is_array($row['requested_scopes'] ?? null)
            && ($replacement === null || ($row['provider'] === $replacement['provider'] && $row['store_id'] === $replacement['store_id'])));
        usort($rows, fn (array $a, array $b) => $b['scope_updated_at'] <=> $a['scope_updated_at']);

        return $rows[0] ?? null;
    }

    private function refresh(array &$state, array $data): ?array
    {
        $key = hash('sha256', $data['refresh_token']);
        $entry = $state['refresh'][$key] ?? null;
        $connection = $entry ? ($state['connections'][$entry['connection']] ?? null) : null;
        if (! $connection || $connection['client_id'] !== $data['client_id']) {
            return null;
        }
        if ($entry['used_at'] !== null) {
            $state['connections'][$connection['id']]['revoked_at'] = now()->timestamp;

            return null;
        }
        $allowed = Access::forConnection($connection);
        if (! $allowed) {
            return null;
        }
        $state['refresh'][$key]['used_at'] = now()->timestamp;

        return $this->issue($state, $connection, $allowed);
    }

    private function issue(array &$state, array $connection, array $scopes): array
    {
        $access = 'sporto_access_'.ConnectionStore::secret();
        $refresh = 'sporto_refresh_'.ConnectionStore::secret();
        $expiresIn = min(3600, $connection['expires_at'] - now()->timestamp);
        $state['access'][hash('sha256', $access)] = [
            'connection' => $connection['id'], 'expires_at' => now()->timestamp + $expiresIn, 'scopes' => $scopes,
        ];
        $state['refresh'][hash('sha256', $refresh)] = [
            'connection' => $connection['id'], 'expires_at' => $connection['expires_at'], 'used_at' => null,
        ];

        return [
            'access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => $expiresIn,
            'refresh_token' => $refresh, 'scope' => implode(' ', $scopes),
        ];
    }
}
