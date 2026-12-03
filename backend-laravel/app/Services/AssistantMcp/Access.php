<?php

namespace App\Services\AssistantMcp;

use App\Enums\PermissionKey;
use App\Models\Store;
use App\Models\User;

final class Access
{
    public const SCOPES = [
        'catalog:read' => ['Ürünler', 'Ürün adı, mağaza ve katalog durumunu okur.', PermissionKey::ADMIN_PRODUCTS_MANAGE],
        'stock:read' => ['Stok', 'Ürün varyantları, SKU ve stok adetlerini okur.', PermissionKey::ADMIN_PRODUCT_INVENTORY],
        'orders:read' => ['Sipariş özeti', 'Sipariş sayısını, durumunu ve ödeme durumunu okur.', PermissionKey::ADMIN_ORDERS_ALL],
    ];

    public static function scopes(?User $user): array
    {
        if (! $user || $user->activity_scope !== 'system_level' || ! $user->status || $user->deactivated_at) {
            return [];
        }

        return array_keys(array_filter(self::SCOPES, fn (array $scope) => $user->can($scope[2]->value)));
    }

    public static function describe(array $scopes): array
    {
        return array_map(fn (string $code) => [
            'code' => $code, 'title' => self::SCOPES[$code][0], 'description' => self::SCOPES[$code][1],
        ], $scopes);
    }

    public static function forConnection(array $connection): array
    {
        if ($connection['revoked_at'] || $connection['expires_at'] <= now()->timestamp) {
            return [];
        }

        $user = User::find($connection['user_id']);
        if (! $user || ! hash_equals($connection['user_stamp'], self::userStamp($user))) {
            return [];
        }
        if ($connection['store_id'] !== null && ! Store::whereKey($connection['store_id'])->exists()) {
            return [];
        }

        return array_values(array_intersect($connection['scopes'], self::scopes($user)));
    }

    public static function userStamp(User $user): string
    {
        return hash('sha256', (string) $user->getAuthPassword());
    }

    public static function canManageAll(User $user): bool
    {
        return $user->activity_scope === 'system_level' && $user->hasRole('Super Admin');
    }

    public static function canSelectStore(User $user): bool
    {
        return $user->can(PermissionKey::ADMIN_STORE_LIST->value);
    }
}
