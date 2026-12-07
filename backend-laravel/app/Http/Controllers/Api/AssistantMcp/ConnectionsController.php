<?php

namespace App\Http\Controllers\Api\AssistantMcp;

use App\Models\Store;
use App\Models\User;
use App\Services\AssistantMcp\Access;
use App\Services\AssistantMcp\CatalogTools;
use App\Services\AssistantMcp\ConnectionStore;
use App\Services\AssistantMcp\OAuth;
use App\Services\AssistantMcp\WriteTools;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final class ConnectionsController
{
    private const NO_CACHE = ['Cache-Control' => 'no-store'];

    public function guide(Request $request): Response
    {
        $this->user($request);

        return response()->view('assistant-mcp.guide', [], 200, self::NO_CACHE + [
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    public function index(Request $request, ConnectionStore $store): JsonResponse
    {
        $user = $this->user($request);
        $canManageAll = Access::canManageAll($user);
        $rows = $store->read(fn (array $state) => array_values(array_filter($state['connections'], fn (array $row) =>
            $canManageAll || $row['user_id'] === $user->id)));
        usort($rows, fn (array $a, array $b) => $b['created_at'] <=> $a['created_at']);
        $users = User::whereIn('id', array_unique(array_column($rows, 'user_id')))->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $stores = Store::whereIn('id', array_filter(array_unique(array_column($rows, 'store_id'))))->pluck('name', 'id');
        $data = array_map(function (array $row) use ($users, $stores): array {
            $owner = $users->get($row['user_id']);

            return [
                'id' => $row['id'], 'owner' => $owner ? trim($owner->first_name.' '.$owner->last_name) : 'Kaldırılmış kullanıcı',
                'owner_id' => $row['user_id'], 'provider' => $row['provider'], 'store' => $row['store_id'] !== null
                    ? $stores->get($row['store_id'], 'Kaldırılmış mağaza') : 'Tüm mağazalar',
                'scopes' => Access::describe($row['scopes']), 'created_at' => $row['created_at'],
                'scope_confirmation_required' => is_array($row['requested_scopes'] ?? null),
                'last_used_at' => $row['last_used_at'], 'expires_at' => $row['expires_at'],
                'revoked_at' => $row['revoked_at'], 'requests' => $row['requests'],
            ];
        }, $rows);

        return response()->json([
            'resource' => OAuth::resource(), 'can_manage_all' => $canManageAll,
            'scopes' => Access::describe(Access::scopes($user)), 'connections' => $data,
            'permission_matrix' => Access::permissionMatrix(),
        ], 200, self::NO_CACHE);
    }

    public function test(Request $request, string $connection, ConnectionStore $store, CatalogTools $tools, WriteTools $writes): JsonResponse
    {
        $user = $this->user($request);
        $row = $store->read(fn (array $state) => $this->find($state, $connection, $user));
        $effective = Access::effective($row);

        return response()->json([
            'active' => $effective['scopes'] !== [], 'scopes' => Access::describe($effective['scopes']),
            'tools' => array_column([...$tools->list($effective['scopes'], $effective['areas']), ...$writes->list($effective + $row)], 'name'),
        ], 200, self::NO_CACHE);
    }

    public function scopes(Request $request, string $connection, ConnectionStore $store): JsonResponse
    {
        $user = $this->user($request);
        $row = $store->read(fn (array $state) => $this->find($state, $connection, $user));

        return response()->json($this->scopeOptions($row), 200, self::NO_CACHE);
    }

    public function updateScopes(Request $request, string $connection, ConnectionStore $store): JsonResponse
    {
        $user = $this->user($request);
        $supported = Access::supportedScopes();
        $values = $request->validate([
            'revision' => 'required|string|size:64',
            'scopes' => 'present|array|max:'.count($supported),
            'scopes.*' => ['string', 'distinct', Rule::in($supported)],
        ]);
        $row = $store->write(function (array &$state) use ($connection, $user, $values, $supported): array {
            $row = $this->find($state, $connection, $user);
            abort_unless(hash_equals($this->scopeRevision($row), $values['revision']), 409);
            $owner = Access::connectionOwner($row);
            abort_unless($owner && $owner->activity_scope === 'system_level' && $owner->status && ! $owner->deactivated_at, 409);
            $allowed = Access::scopes($owner, $row['store_id']);
            abort_if(array_diff($values['scopes'], $allowed), 403);

            $approved = $row['approved_scopes'] ?? $row['scopes'];
            $selected = array_values(array_intersect($supported, $values['scopes']));
            $enabled = array_values(array_intersect($selected, $approved));

            $row['approved_scopes'] = $approved;
            $row['scopes'] = $enabled;
            $row['requested_scopes'] = $selected !== $enabled ? $selected : null;
            $row['scope_updated_at'] = now()->timestamp;
            $state['connections'][$connection] = $row;

            return $row;
        });

        return response()->json($this->scopeOptions($row), 200, self::NO_CACHE);
    }

    public function revoke(Request $request, string $connection, ConnectionStore $store): JsonResponse
    {
        $user = $this->user($request);
        $store->write(function (array &$state) use ($user, $connection): void {
            $row = $this->find($state, $connection, $user);
            $state['connections'][$connection]['revoked_at'] = $row['revoked_at'] ?? now()->timestamp;
        });

        return response()->json(['revoked' => true], 200, self::NO_CACHE);
    }

    private function scopeOptions(array $row): array
    {
        $allowed = Access::scopes(Access::connectionOwner($row), $row['store_id']);
        $approved = $row['approved_scopes'] ?? $row['scopes'];
        $active = array_intersect($row['scopes'], $allowed);
        $selected = array_intersect($row['requested_scopes'] ?? $row['scopes'], $allowed);
        $scopes = array_map(fn (array $scope): array => $scope + [
            'available' => in_array($scope['code'], $allowed, true),
            'approved' => in_array($scope['code'], $approved, true),
            'active' => in_array($scope['code'], $active, true),
            'selected' => in_array($scope['code'], $selected, true),
        ], Access::describe(Access::supportedScopes()));

        return [
            'revision' => $this->scopeRevision($row),
            'scopes' => $scopes,
            'requires_confirmation' => array_diff($selected, $approved) !== [],
        ];
    }

    private function scopeRevision(array $row): string
    {
        return hash('sha256', json_encode([
            $row['approved_scopes'] ?? $row['scopes'], $row['scopes'], $row['requested_scopes'] ?? null,
            $row['expires_at'], $row['revoked_at'], $row['scope_updated_at'] ?? null,
        ], JSON_THROW_ON_ERROR));
    }

    private function find(array $state, string $id, User $user): array
    {
        $row = $state['connections'][$id] ?? null;
        abort_unless($row && ($row['user_id'] === $user->id || Access::canManageAll($user)), 404);

        return $row;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->activity_scope === 'system_level' && $user->status && ! $user->deactivated_at, 403);

        return $user;
    }
}
