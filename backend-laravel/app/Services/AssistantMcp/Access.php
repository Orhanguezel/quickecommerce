<?php

namespace App\Services\AssistantMcp;

use App\Enums\PermissionKey;
use App\Models\Store;
use App\Models\User;

final class Access
{
    public const SCOPES = [
        'catalog:read' => ['Ürünler', 'Ürün adı, mağaza ve katalog durumunu okur.'],
        'stock:read' => ['Stok', 'Ürün varyantı, SKU ve stok adedini okur.'],
        'orders:read' => ['Sipariş özeti', 'Sipariş sayısını, durumunu ve ödeme durumunu okur.'],
        'taxonomy:read' => ['Katalog yönetimi', 'Kategori, marka, özellik, etiket ve birimleri okur.'],
        'sales:read' => ['Siparişler, POS ve iadeler', 'Sipariş, POS ve iade kayıtlarının işlem durumunu okur.'],
        'logistics:read' => ['Kargo ve teslimat', 'Gönderi, iade kargosu, teslimat görevlisi, araç ve bölge durumunu okur.'],
        'stores:read' => ['Mağazalar ve satıcılar', 'Mağaza, satıcı, abonelik ve duyuru durumlarını okur.'],
        'customers:read' => ['Müşteri, sadakat ve sepetler', 'Müşteri kayıt durumunu, puan hareketlerini ve sepet geri kazanımını okur.'],
        'campaigns:read' => ['Kampanyalar ve kuponlar', 'Kupon kullanımı, fırsat, kargo kampanyası ve banner durumlarını okur.'],
        'finance:read' => ['Finans', 'Cüzdan, hareket ve çekim tutarlarının durumunu okur.'],
        'support:read' => ['Destek ve geri bildirim', 'Destek talepleri, yorumlar ve ürün sorularının durumunu okur.'],
        'content:read' => ['İçerik ve SEO', 'Blog, site sayfası, slider, medya ve site haritası bilgilerini okur.'],
        'staff:read' => ['Personel, roller ve bildirimler', 'Personel durumu, rol ve bildirim kayıtlarını okur.'],
        'reports:read' => ['Trafik ve raporlar', 'Botlar hariç trafik olaylarını sayar.'],
        'system:read' => ['Sistem ayarları', 'Para birimi, bölge, e-posta şablonu, ödeme ve SMS sağlayıcı durumlarını okur.'],
        'channels:read' => ['WhatsApp ve Sohbet Merkezi', 'WhatsApp şablonları, sohbet ve bilgi bankası durumlarını okur.'],
    ];

    private const ORIGINAL_PERMISSIONS = [
        'catalog:read' => PermissionKey::ADMIN_PRODUCTS_MANAGE,
        'stock:read' => PermissionKey::ADMIN_PRODUCT_INVENTORY,
        'orders:read' => PermissionKey::ADMIN_ORDERS_ALL,
    ];

    public static function scopes(?User $user, ?int $store = null): array
    {
        return self::capabilities($user, $store)['scopes'];
    }

    private static function capabilities(?User $user, ?int $store): array
    {
        if (! $user || $user->activity_scope !== 'system_level' || ! $user->status || $user->deactivated_at) {
            return ['scopes' => [], 'areas' => []];
        }

        $original = array_keys(array_filter(self::ORIGINAL_PERMISSIONS, fn (PermissionKey $permission) => $user->can($permission->value)));
        $areas = AdminData::allowed($user, $store);
        $scopes = array_values(array_unique([...$original, ...array_map(AdminData::scope(...), $areas)]));

        return ['scopes' => $scopes, 'areas' => $areas];
    }

    public static function describe(array $scopes): array
    {
        return array_map(fn (string $code) => [
            'code' => $code, 'title' => self::SCOPES[$code][0], 'description' => self::SCOPES[$code][1],
        ], $scopes);
    }

    public static function forConnection(array $connection): array
    {
        return self::effective($connection)['scopes'];
    }

    public static function effective(array $connection): array
    {
        $empty = ['scopes' => [], 'areas' => []];
        $user = self::connectionOwner($connection);
        if (! $user) {
            return $empty;
        }

        $capabilities = self::capabilities($user, $connection['store_id']);
        $scopes = array_values(array_intersect($connection['scopes'], $capabilities['scopes']));
        $areas = array_values(array_filter($capabilities['areas'], fn (string $area) => in_array(AdminData::scope($area), $scopes, true)));

        return ['scopes' => $scopes, 'areas' => $areas];
    }

    public static function connectionOwner(array $connection): ?User
    {
        if ($connection['revoked_at'] || $connection['expires_at'] <= now()->timestamp) {
            return null;
        }

        $user = User::find($connection['user_id']);
        if (! $user || ! hash_equals($connection['user_stamp'], self::userStamp($user))) {
            return null;
        }
        if ($connection['store_id'] !== null && ! Store::whereKey($connection['store_id'])->exists()) {
            return null;
        }

        return $user;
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
