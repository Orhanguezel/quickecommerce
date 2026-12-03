<?php

namespace App\Http\Controllers\Api\AssistantMcp;

use App\Models\Store;
use App\Models\User;
use App\Services\AssistantMcp\Access;
use App\Services\AssistantMcp\CatalogTools;
use App\Services\AssistantMcp\ConnectionStore;
use App\Services\AssistantMcp\OAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ConnectionsController
{
    private const NO_CACHE = ['Cache-Control' => 'no-store'];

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
                'last_used_at' => $row['last_used_at'], 'expires_at' => $row['expires_at'],
                'revoked_at' => $row['revoked_at'], 'requests' => $row['requests'],
            ];
        }, $rows);

        return response()->json([
            'resource' => OAuth::resource(), 'can_manage_all' => $canManageAll,
            'scopes' => Access::describe(Access::scopes($user)), 'connections' => $data,
        ], 200, self::NO_CACHE);
    }

    public function test(Request $request, string $connection, ConnectionStore $store, CatalogTools $tools): JsonResponse
    {
        $user = $this->user($request);
        $row = $store->read(fn (array $state) => $this->find($state, $connection, $user));
        $effective = Access::effective($row);

        return response()->json([
            'active' => $effective['scopes'] !== [], 'scopes' => Access::describe($effective['scopes']),
            'tools' => array_column($tools->list($effective['scopes'], $effective['areas']), 'name'),
        ], 200, self::NO_CACHE);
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
