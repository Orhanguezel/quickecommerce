<?php

namespace App\Http\Controllers\Api\AssistantMcp;

use App\Models\Store;
use App\Models\User;
use App\Services\AssistantMcp\Access;
use App\Services\AssistantMcp\OAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

final class OAuthController
{
    private const NO_CACHE = ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache', 'Referrer-Policy' => 'no-referrer'];

    public function resource(): JsonResponse
    {
        return response()->json([
            'resource' => OAuth::resource(), 'authorization_servers' => [OAuth::issuer()],
            'scopes_supported' => Access::supportedScopes(), 'bearer_methods_supported' => ['header'],
            'resource_documentation' => config('assistant_mcp.panel').'/tr/admin/system-management/asistan/dokumantasyon',
        ]);
    }

    public function server(): JsonResponse
    {
        $base = OAuth::resource().'/oauth';

        return response()->json([
            'issuer' => OAuth::issuer(), 'authorization_endpoint' => $base.'/authorize',
            'token_endpoint' => $base.'/token', 'registration_endpoint' => $base.'/register',
            'code_challenge_methods_supported' => ['S256'],
            'response_types_supported' => ['code'], 'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'token_endpoint_auth_methods_supported' => ['none'], 'scopes_supported' => Access::supportedScopes(),
            'client_id_metadata_document_supported' => false,
            'authorization_response_iss_parameter_supported' => true,
        ]);
    }

    public function register(Request $request, OAuth $oauth): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'redirect_uris' => 'required|array|min:1|max:5',
            'redirect_uris.*' => 'required|string|max:300|distinct',
            'token_endpoint_auth_method' => 'sometimes|in:none',
        ]);
        if ($validator->fails()) {
            return $this->error('invalid_client_metadata');
        }
        $redirects = array_values($validator->validated()['redirect_uris']);
        $providers = array_map(OAuth::provider(...), $redirects);
        if (in_array(null, $providers, true) || count(array_unique($providers)) !== 1) {
            return $this->error('invalid_redirect_uri');
        }

        return response()->json([
            'client_id' => $oauth->register($redirects), 'client_id_issued_at' => now()->timestamp,
            'redirect_uris' => $redirects, 'client_name' => $providers[0],
            'token_endpoint_auth_method' => 'none',
            'grant_types' => ['authorization_code', 'refresh_token'], 'response_types' => ['code'],
        ], 201, self::NO_CACHE);
    }

    public function authorize(Request $request, OAuth $oauth): Response
    {
        $validator = Validator::make($request->query(), [
            'response_type' => 'required|in:code',
            'client_id' => ['required', 'regex:/^sportoc_[A-Za-z0-9_-]{32,4096}$/D'],
            'redirect_uri' => 'required|string|max:300',
            'state' => 'nullable|string|max:1024',
            'resource' => ['nullable', Rule::in([OAuth::resource()])],
            'scope' => 'nullable|string|max:1024',
            'code_challenge' => ['required', 'regex:/^[A-Za-z0-9_-]{43}$/D'],
            'code_challenge_method' => 'required|in:S256',
        ]);
        if ($validator->fails()) {
            return $this->error('invalid_request');
        }
        $data = $validator->validated();
        $supported = Access::supportedScopes();
        $data['scopes'] = isset($data['scope']) ? preg_split('/\s+/', trim($data['scope']), -1, PREG_SPLIT_NO_EMPTY) : $supported;
        if (! $data['scopes'] || array_diff($data['scopes'], $supported)) {
            return $this->error('invalid_scope');
        }
        if (! ($pending = $oauth->begin($data))) {
            return $this->error('invalid_client');
        }
        [$id, $browser] = $pending;
        $cookie = Cookie::create(OAuth::cookie($id), $browser, now()->addMinutes(15), '/', null, true, true, false, 'lax');

        return redirect()->away(config('assistant_mcp.panel').'/tr/asistan-baglan?istek='.$id, 303, self::NO_CACHE)->withCookie($cookie);
    }

    public function pending(Request $request, string $flow, OAuth $oauth): JsonResponse
    {
        $user = $this->user($request);
        $pending = $this->resolvePending($request, $flow, $oauth);
        $allowed = array_values(array_intersect($pending['scopes'], Access::scopes($user)));
        $stores = Access::canSelectStore($user) ? Store::orderBy('name')->get(['id', 'name']) : [];

        return response()->json([
            'provider' => OAuth::provider($pending['redirect_uri']),
            'scopes' => Access::describe($allowed), 'stores' => $stores, 'durations' => OAuth::DAYS,
        ] + $oauth->scopePreference($pending, $user), 200, self::NO_CACHE);
    }

    public function decision(Request $request, string $flow, OAuth $oauth): JsonResponse
    {
        $user = $this->user($request);
        $pending = $this->resolvePending($request, $flow, $oauth);
        $supported = Access::supportedScopes();
        $validated = $request->validate([
            'allow' => 'required|boolean',
            'scopes' => 'required_if:allow,true|array|max:'.count($supported),
            'scopes.*' => ['string', 'distinct', Rule::in($supported)],
            'days' => ['required_if:allow,true', 'integer', Rule::in(OAuth::DAYS)],
            'store_id' => 'nullable|integer|min:1',
        ]);
        $scopes = $validated['scopes'] ?? [];
        $storeId = isset($validated['store_id']) ? (int) $validated['store_id'] : null;
        if ($validated['allow']) {
            abort_if(! $scopes || array_diff($scopes, array_intersect(Access::scopes($user), $pending['scopes'])), 403);
            abort_if($storeId !== null && (! Access::canSelectStore($user) || ! Store::whereKey($storeId)->exists()), 403);
            $scopes = array_values(array_intersect($scopes, Access::scopes($user, $storeId)));
            abort_if(! $scopes, 403, 'Seçilen mağaza için izin verilen bir kapsam bulunamadı.');
        }

        $redirect = $oauth->decide($flow, (string) $request->cookie(OAuth::cookie($flow)), $user, (bool) $validated['allow'], $scopes, (int) ($validated['days'] ?? 7), $storeId);
        abort_if(! $redirect, 410);

        return response()->json(['redirect_uri' => $redirect], 200, self::NO_CACHE)
            ->withCookie(Cookie::create(OAuth::cookie($flow), '', 1, '/', null, true, true, false, 'lax'));
    }

    public function token(Request $request, OAuth $oauth): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'client_id' => ['required', 'regex:/^sportoc_[A-Za-z0-9_-]{32,4096}$/D'],
            'grant_type' => 'required|in:authorization_code,refresh_token',
            'resource' => ['nullable', Rule::in([OAuth::resource()])],
            'code' => ['required_if:grant_type,authorization_code', 'regex:/^[A-Za-z0-9_-]{43}$/D'],
            'redirect_uri' => 'required_if:grant_type,authorization_code|string|max:300',
            'code_verifier' => ['required_if:grant_type,authorization_code', 'regex:/^[A-Za-z0-9._~-]{43,128}$/D'],
            'refresh_token' => ['required_if:grant_type,refresh_token', 'regex:/^sporto_refresh_[A-Za-z0-9_-]{43}$/D'],
        ]);
        if ($validator->fails() || $request->has('client_secret') || $request->has('client_assertion')) {
            return $this->error('invalid_request');
        }

        $tokens = $oauth->exchange($validator->validated());

        return $tokens ? response()->json($tokens, 200, self::NO_CACHE) : $this->error('invalid_grant');
    }

    private function resolvePending(Request $request, string $flow, OAuth $oauth): array
    {
        abort_unless($request->headers->get('Origin') === config('assistant_mcp.panel'), 403);
        $pending = $oauth->pending($flow, (string) $request->cookie(OAuth::cookie($flow)));
        abort_if(! $pending, 410, 'Bağlantı isteğinin süresi doldu veya istek başka bir tarayıcıda başlatıldı.');

        return $pending;
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->activity_scope === 'system_level' && $user->status && ! $user->deactivated_at, 403);

        return $user;
    }

    private function error(string $error): JsonResponse
    {
        return response()->json(['error' => $error], 400, self::NO_CACHE);
    }
}
