<?php

namespace App\Services\AssistantMcp;

use App\Enums\PermissionKey as Permission;
use App\Models\User;
use App\Services\GrowthJournal\Access as GrowthAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class AdminData
{
    /** Dataset, scope, panel permission, table, projected columns and fixed row restrictions. */
    private const AREAS = [
        'kategoriler' => ['taxonomy:read', Permission::ADMIN_PRODUCT_CATEGORY_LIST, 'product_category',
            ['category_name', 'category_slug', 'parent_id', 'category_level', 'store_id', 'status'], 'store_id'],
        'markalar' => ['taxonomy:read', Permission::ADMIN_PRODUCT_BRAND_LIST, 'product_brand',
            ['brand_name', 'brand_slug', 'status', 'display_order']],
        'urun_ozellikleri' => ['taxonomy:read', Permission::PRODUCT_ATTRIBUTE_LIST, 'product_attributes',
            ['name', 'product_type', 'category_id', 'status']],
        'etiketler' => ['taxonomy:read', Permission::ADMIN_PRODUCT_TAG_LIST, 'tags', ['name']],
        'birimler' => ['taxonomy:read', Permission::ADMIN_PRODUCT_UNIT_LIST, 'units', ['name']],

        'siparisler' => ['sales:read', Permission::ADMIN_ORDERS_ALL, 'orders',
            ['order_master_id', 'store_id', 'order_type', 'status', 'payment_status', 'refund_status', 'invoice_number', 'created_at'], 'store_id'],
        'siparis_tutarlari' => ['sales:read', Permission::ADMIN_ORDERS_ALL, 'order_masters',
            ['order_amount', 'paid_amount', 'currency_code', 'payment_status', 'created_at']],
        'pos_siparisleri' => ['sales:read', [Permission::ADMIN_POS_SALES, Permission::ADMIN_POS_ORDERS], 'orders',
            ['order_master_id', 'store_id', 'status', 'payment_status', 'created_at'], 'store_id', false, ['order_type' => 'pos']],
        'iade_talepleri' => ['sales:read', [Permission::ADMIN_ORDERS_ALL, Permission::ADMIN_ORDERS_RETURNED_OR_REFUND_REQUEST], 'order_refunds',
            ['order_id', 'store_id', 'order_refund_reason_id', 'status', 'amount', 'created_at'], 'store_id'],

        'gonderiler' => ['logistics:read', Permission::ADMIN_ORDERS_ALL, 'cargo_shipments',
            ['order_id', 'store_id', 'carrier_name', 'status', 'created_at', 'updated_at'], 'store_id'],
        'iade_gonderileri' => ['logistics:read', [Permission::ADMIN_ORDERS_ALL, Permission::ADMIN_ORDERS_RETURNED_OR_REFUND_REQUEST], 'return_shipments',
            ['order_id', 'store_id', 'order_refund_id', 'carrier_name', 'status', 'created_at'], 'store_id'],
        'teslimat_gorevlileri' => ['logistics:read', Permission::ADMIN_DELIVERYMAN_MANAGE_LIST, 'delivery_men',
            ['store_id', 'vehicle_type_id', 'area_id', 'is_verified', 'status'], 'store_id', true],
        'arac_tipleri' => ['logistics:read', Permission::ADMIN_DELIVERYMAN_VEHICLE_TYPE, 'vehicle_types',
            ['name', 'capacity', 'max_distance', 'status']],
        'teslimat_bolgeleri' => ['logistics:read', Permission::ADMIN_GEO_AREA_MANAGE, 'store_areas',
            ['name', 'state', 'city', 'status']],

        'magazalar' => ['stores:read', Permission::ADMIN_STORE_LIST, 'stores',
            ['name', 'slug', 'status', 'subscription_type', 'fulfillment_model', 'enable_saling', 'created_at'], 'id', true],
        'saticilar' => ['stores:read', Permission::ADMIN_SELLER_MANAGEMENT, 'users',
            ['slug', 'store_owner', 'status', 'created_at'], null, true, ['activity_scope' => 'store_level']],
        'magaza_tipleri' => ['stores:read', Permission::ADMIN_STORE_TYPE_MANAGE, 'store_types', ['name', 'type', 'status']],
        'magaza_abonelikleri' => ['stores:read', Permission::ADMIN_SUBSCRIPTION_STORE_PACKAGE_MANAGE, 'store_subscriptions',
            ['store_id', 'name', 'type', 'validity', 'payment_status', 'expire_date', 'status'], 'store_id'],
        'abonelik_paketleri' => ['stores:read', Permission::ADMIN_SUBSCRIPTION_PACKAGE_MANAGE, 'subscriptions',
            ['name', 'type', 'validity', 'order_limit', 'product_limit', 'status']],
        'magaza_duyurulari' => ['stores:read', Permission::ADMIN_NOTICE_MANAGEMENT, 'store_notices',
            ['title', 'type', 'priority', 'active_date', 'expire_date', 'status']],

        'musteri_kayit_durumu' => ['customers:read', Permission::ADMIN_CUSTOMER_MANAGEMENT_LIST, 'customers',
            ['status', 'is_guest', 'email_verified', 'created_at'], null, true],
        'bulten_abonelik_durumlari' => ['customers:read', Permission::ADMIN_CUSTOMER_SUBSCRIBED_MAIL_LIST, 'subscribers',
            ['is_subscribed', 'unsubscribed_at', 'created_at']],
        'sadakat_hareketleri' => ['customers:read', Permission::ADMIN_CUSTOMER_MANAGEMENT_LIST, 'loyalty_point_transactions',
            ['points', 'type', 'reference_type', 'expires_at', 'created_at']],
        'terk_edilen_sepetler' => ['customers:read', Permission::ADMIN_DASHBOARD, 'abandoned_carts',
            ['item_count', 'cart_total', 'currency_code', 'abandoned_at', 'reminder_count_30d', 'recovered_at']],

        'kuponlar' => ['campaigns:read', Permission::ADMIN_COUPON_MANAGE, 'coupons', ['title', 'status', 'created_at']],
        'kupon_kullanimlari' => ['campaigns:read', Permission::ADMIN_COUPON_LINE_MANAGE, 'coupon_lines',
            ['coupon_id', 'discount_type', 'discount', 'usage_limit', 'usage_count', 'start_date', 'end_date', 'status']],
        'firsatlar' => ['campaigns:read', Permission::ADMIN_PROMOTIONAL_FLASH_SALE_MANAGE, 'flash_sales',
            ['title', 'start_time', 'end_time', 'status']],
        'firsat_urunleri' => ['campaigns:read', Permission::ADMIN_PROMOTIONAL_FLASH_SALE_JOIN_DEALS, 'flash_sale_products',
            ['flash_sale_id', 'product_id', 'store_id', 'status', 'created_at'], 'store_id'],
        'kargo_kampanyalari' => ['campaigns:read', Permission::ADMIN_PROMOTIONAL_SHIPPING_CAMPAIGN, 'shipping_campaigns',
            ['title', 'min_order_value', 'status']],
        'bannerlar' => ['campaigns:read', Permission::ADMIN_PROMOTIONAL_BANNER_MANAGE, 'banners',
            ['title', 'store_id', 'location', 'display_order', 'status'], 'store_id'],

        'cuzdanlar' => ['finance:read', Permission::ADMIN_WALLET_MANAGE, 'wallets',
            ['owner_type', 'balance', 'earnings', 'withdrawn', 'refunds', 'status'], null, true],
        'cuzdan_hareketleri' => ['finance:read', Permission::ADMIN_WALLET_TRANSACTION, 'wallet_transactions',
            ['wallet_id', 'amount', 'type', 'purpose', 'payment_status', 'status', 'currency_code', 'created_at']],
        'para_cekme_talepleri' => ['finance:read', Permission::ADMIN_FINANCIAL_WITHDRAW_MANAGE_HISTORY, 'wallet_withdrawals_transactions',
            ['wallet_id', 'owner_type', 'amount', 'fee', 'status', 'approved_at', 'created_at']],

        'destek_talepleri' => ['support:read', Permission::ADMIN_SUPPORT_TICKETS_MANAGE, 'tickets',
            ['department_id', 'store_id', 'priority', 'status', 'resolved_at', 'created_at'], 'store_id', true],
        'destek_departmanlari' => ['support:read', Permission::ADMIN_TICKETS_DEPARTMENT, 'departments', ['name', 'status']],
        'urun_yorum_durumlari' => ['support:read', Permission::ADMIN_FEEDBACK_REVIEWS, 'reviews',
            ['store_id', 'reviewable_type', 'reviewable_id', 'rating', 'status', 'created_at'], 'store_id', true],
        'urun_soru_durumlari' => ['support:read', Permission::ADMIN_FEEDBACK_QUESTIONS, 'product_queries',
            ['store_id', 'product_id', 'status', 'replied_at', 'created_at'], 'store_id', true],

        'blog_yazilari' => ['content:read', Permission::ADMIN_BLOG_MANAGE, 'blogs',
            ['title', 'slug', 'category_id', 'visibility', 'status', 'schedule_date', 'updated_at']],
        'blog_kategorileri' => ['content:read', Permission::ADMIN_BLOG_CATEGORY_MANAGE, 'blog_categories',
            ['name', 'slug', 'status']],
        'site_sayfalari' => ['content:read', Permission::ADMIN_PAGES_LIST, 'pages',
            ['title', 'slug', 'page_type', 'status', 'updated_at']],
        'sliderlar' => ['content:read', Permission::ADMIN_SLIDER_MANAGE_LIST, 'sliders',
            ['title', 'platform', 'status', 'updated_at']],
        'medya_dosya_turleri' => ['content:read', Permission::ADMIN_MEDIA_MANAGE, 'media',
            ['format', 'file_size', 'dimensions', 'created_at'], null, false, ['visibility' => 'public']],
        'site_haritalari' => ['content:read', Permission::SITEMAP_SETTINGS, 'sitemaps',
            ['filename', 'generated_at', 'size']],

        'personel_durumlari' => ['staff:read', Permission::ADMIN_STAFF_LIST, 'users',
            ['activity_scope', 'status', 'created_at'], null, true, ['activity_scope' => 'system_level']],
        'roller' => ['staff:read', Permission::USERS_ROLE_LIST, 'roles', ['available_for', 'name', 'status', 'read_only']],
        'bildirim_durumlari' => ['staff:read', Permission::ADMIN_NOTIFICATION_MANAGEMENT, 'universal_notifications',
            ['notifiable_type', 'status', 'created_at']],

        'trafik_olay_ozeti' => ['reports:read', Permission::ADMIN_FUNNEL_ANALYTICS, null, []],
        'katalog_veri_kaynagi_calismalari' => ['reports:read', Permission::ADMIN_DASHBOARD, 'scraper_runs',
            ['source_name', 'started_at', 'finished_at', 'exit_code', 'products_scraped', 'duration_seconds']],

        'para_birimleri' => ['system:read', Permission::CURRENCIES_MANAGE, 'currencies',
            ['name', 'code', 'exchange_rate', 'is_default', 'status']],
        'bolgeler' => ['system:read', Permission::ADMIN_AREA_LIST, 'areas', ['name', 'city_id', 'status']],
        'eposta_sablonlari' => ['system:read', Permission::EMAIL_TEMPLATES, 'email_templates', ['name', 'type', 'status']],
        'odeme_gecidi_durumlari' => ['system:read', Permission::ADMIN_PAYMENT_SETTINGS, 'payment_gateways',
            ['name', 'slug', 'is_test_mode', 'status']],
        'sms_saglayici_durumlari' => ['system:read', Permission::ADMIN_SMS_GATEWAY_SETTINGS, 'sms_providers', ['name', 'slug', 'status']],

        'whatsapp_sablonlari' => ['channels:read', 'whatsapp.manage', 'whatsapp_templates',
            ['name', 'language', 'status', 'category', 'checked_at']],
        'asistan_gorusme_durumlari' => ['channels:read', Permission::ADMIN_CHAT_SETTINGS, 'ai_chat_conversations',
            ['status', 'support_notified_at', 'created_at', 'updated_at']],
        'asistan_bilgi_bankasi_durumu' => ['channels:read', Permission::ADMIN_CHAT_SETTINGS, 'ai_chat_knowledge',
            ['category', 'is_active', 'sort_order', 'updated_at']],

        'buyume_gorevleri' => ['growth:read', GrowthAccess::PERMISSION, 'growth_tasks',
            ['title', 'owner', 'status', 'due_date', 'done_date', 'created_at']],
        'buyume_hikayeleri' => ['growth:read', GrowthAccess::PERMISSION, 'growth_stories',
            ['title', 'entry_date', 'kind', 'task_id']],
    ];

    public static function allowed(User $user, ?int $store): array
    {
        $permissionChecks = [];
        $allowed = [];
        foreach (self::AREAS as $area => $dataset) {
            if ($store !== null && ! isset($dataset[4])) {
                continue;
            }

            $requirements = is_array($dataset[1]) ? $dataset[1] : [$dataset[1]];
            foreach ($requirements as $permission) {
                $permission = $permission instanceof Permission ? $permission->value : $permission;
                $permissionChecks[$permission] ??= $permission === GrowthAccess::PERMISSION
                    ? GrowthAccess::for($user)['view']
                    : $user->can($permission);
                if (! $permissionChecks[$permission]) {
                    continue 2;
                }
            }

            $allowed[] = $area;
        }

        return $allowed;
    }

    public static function scope(string $area): string
    {
        return self::AREAS[$area][0];
    }

    public function tools(array $areas): array
    {
        $groups = [];
        foreach ($areas as $area) {
            $groups[self::scope($area)][] = $area;
        }

        $tools = [];
        foreach ($groups as $scope => $areaList) {
            [$title, $description] = Access::SCOPES[$scope];
            $schema = [
                'type' => 'object',
                'required' => ['alan'],
                'additionalProperties' => false,
                'properties' => [
                    'alan' => ['type' => 'string', 'enum' => $areaList],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'default' => 10],
                    'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Tek kaydı numarasıyla getirin.'],
                    'onceki_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Sonuçtaki sonraki_imlec değerini kullanın.'],
                    'magaza_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Mağaza kapsamı olan bir alanı filtreleyin.'],
                    'gun' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 30, 'description' => 'Trafik özetinin gün aralığı.'],
                ],
            ];
            $tools[] = CatalogTools::definition(self::toolName($scope), $title.'. '.$description, $scope, $schema);
        }

        return $tools;
    }

    public function call(string $tool, array $args, array $connection): ?array
    {
        $area = $args['alan'] ?? null;
        if (! is_string($area) || ! in_array($area, $connection['areas'] ?? [], true)
            || $tool !== self::toolName(self::scope($area))) {
            return null;
        }

        $dataset = self::AREAS[$area];
        $rules = $dataset[2] === null
            ? ['gun' => 'sometimes|integer|min:1|max:30']
            : [
                'limit' => 'sometimes|integer|min:1|max:30',
                'id' => 'sometimes|integer|min:1|prohibits:onceki_id',
                'onceki_id' => 'sometimes|integer|min:1',
                'magaza_id' => 'sometimes|integer|min:1',
            ];
        $values = array_diff_key($args, ['alan' => true]);
        $validator = Validator::make($values, $rules);
        if ($validator->fails() || array_diff_key($values, $rules)) {
            return CatalogTools::inputError('Parametreleri seçilen alana göre girin.');
        }

        $values = $validator->validated();
        if ($dataset[2] === null) {
            return CatalogTools::result($this->traffic((int) ($values['gun'] ?? 7)));
        }

        [, , $table, $columns] = $dataset;
        $storeColumn = $dataset[4] ?? null;
        $store = $connection['store_id'];
        $requestedStore = isset($values['magaza_id']) ? (int) $values['magaza_id'] : null;
        if ($requestedStore !== null && (! $storeColumn || ($store !== null && $store !== $requestedStore))) {
            return CatalogTools::inputError('Bu alan veya bağlantı istenen mağaza filtresine izin vermiyor.');
        }

        $store ??= $requestedStore;
        $query = DB::table($table)->select(['id', ...$columns]);
        if ($store !== null) {
            $query->where($storeColumn, $store);
        }
        if ($dataset[5] ?? false) {
            $query->whereNull('deleted_at');
        }
        if (isset($dataset[6])) {
            $query->where($dataset[6]);
        }
        if (isset($values['id'])) {
            $query->where('id', $values['id']);
        }
        if (isset($values['onceki_id'])) {
            $query->where('id', '<', $values['onceki_id']);
        }

        $limit = (int) ($values['limit'] ?? 10);
        $rows = $query->orderByDesc('id')->limit($limit + 1)->get();
        $items = $rows->take($limit)->values();

        return CatalogTools::result([
            'alan' => $area,
            'magaza_id' => $store,
            'kayitlar' => $items,
            'sonraki_imlec' => $rows->count() > $limit ? (int) $items->last()->id : null,
        ]);
    }

    private static function toolName(string $scope): string
    {
        return 'yonetim_'.strstr($scope, ':', true);
    }

    private function traffic(int $days): array
    {
        $since = now()->subDays($days);

        return [
            'alan' => 'trafik_olay_ozeti',
            'gun' => $days,
            'baslangic' => $since->toIso8601String(),
            'olaylar' => DB::table('funnel_events')->where('created_at', '>=', $since)->where('is_bot', false)
                ->select('event')->selectRaw('count(*) as adet')->groupBy('event')->orderByDesc('adet')->limit(30)->get(),
        ];
    }
}
