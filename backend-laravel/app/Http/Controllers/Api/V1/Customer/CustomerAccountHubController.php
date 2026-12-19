<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Controller;
use App\Http\Resources\Product\ProductPublicResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\SellerApplication;
use App\Models\Store;
use App\Models\User;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class CustomerAccountHubController extends Controller
{
    public function __construct(
        private readonly LoyaltyService $loyaltyService,
    ) {
    }

    /**
     * GET /api/v1/customer/account-hub
     * Kişisel Hesap Merkezi 2.0: Yalnızca oturum açmış müşteriye ait gerçek verilerle
     * sipariş/iade/destek özeti, ayrıştırılmış cüzdan-puan-kupon görünümü,
     * kişiselleştirme tercihlerine saygılı öneriler ve güvenli alıcı-satıcı geçiş durumu.
     */
    public function overview(Request $request): JsonResponse
    {
        $customer = auth('api_customer')->user();
        if (! $customer) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $customerId = (int) $customer->id;
        $now = Carbon::now();

        $statusLabels = [
            'pending' => 'Sipariş Alındı',
            'confirmed' => 'Onaylandı',
            'processing' => 'Hazırlanıyor',
            'shipped' => 'Kargoda',
            'delivered' => 'Teslim Edildi',
            'cancelled' => 'İptal Edildi',
            'returned' => 'İade Edildi',
        ];

        // 1. Siparişler ve sipariş sonrası (kargo / iade) özeti — strictly scoped to customer_id
        $baseOrderQuery = Order::query()
            ->join('order_masters', 'order_masters.id', '=', 'orders.order_master_id')
            ->where('order_masters.customer_id', $customerId)
            ->where(function ($q) {
                $q->whereNull('order_masters.is_test')->orWhere('order_masters.is_test', 0);
            });

        $totalOrders = (clone $baseOrderQuery)->count();
        $activeOrders = (clone $baseOrderQuery)
            ->whereIn('orders.status', ['pending', 'confirmed', 'processing', 'shipped'])
            ->count();
        $deliveredOrders = (clone $baseOrderQuery)
            ->where('orders.status', 'delivered')
            ->count();

        $pendingRefunds = 0;
        if (Schema::hasTable('order_refunds')) {
            $pendingRefunds = (int) DB::table('order_refunds')
                ->join('orders', 'orders.id', '=', 'order_refunds.order_id')
                ->join('order_masters', 'order_masters.id', '=', 'orders.order_master_id')
                ->where('order_masters.customer_id', $customerId)
                ->whereIn('order_refunds.status', ['pending', 'processing', 'approved'])
                ->count();
        }

        $recentOrders = (clone $baseOrderQuery)
            ->leftJoin('stores', 'stores.id', '=', 'orders.store_id')
            ->orderByDesc('orders.created_at')
            ->limit(4)
            ->get([
                'orders.id',
                'orders.invoice_number',
                'orders.status',
                'orders.payment_status',
                'orders.order_amount',
                'orders.created_at',
                'stores.name as store_name',
            ])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'invoice_number' => (string) ($row->invoice_number ?? ''),
                'status' => (string) $row->status,
                'status_label' => $statusLabels[$row->status] ?? (string) $row->status,
                'payment_status' => (string) ($row->payment_status ?? ''),
                'order_amount' => round((float) $row->order_amount, 2),
                'store_name' => $row->store_name ? (string) $row->store_name : null,
                'created_at' => $row->created_at ? Carbon::parse($row->created_at)->toIso8601String() : null,
            ])
            ->values();

        // 2. Açık destek talepleri özeti
        $openTicketsCount = 0;
        if (Schema::hasTable('tickets')) {
            $openTicketsCount = (int) DB::table('tickets')
                ->where('customer_id', $customerId)
                ->where('status', 1)
                ->count();
        }

        // 3. Ayrıştırılmış Finansal Özet: Gerçek Cüzdan Bakiyesi vs Sadakat Puanı vs Kuponlar
        $walletBalance = 0.0;
        $walletEarnings = 0.0;
        $walletWithdrawn = 0.0;
        if (Schema::hasTable('wallets')) {
            $walletRow = DB::table('wallets')
                ->where('owner_id', $customerId)
                ->where('owner_type', 'App\\Models\\Customer')
                ->first(['balance', 'earnings', 'withdrawn']);
            if ($walletRow) {
                $walletBalance = round((float) ($walletRow->balance ?? 0), 2);
                $walletEarnings = round((float) ($walletRow->earnings ?? 0), 2);
                $walletWithdrawn = round((float) ($walletRow->withdrawn ?? 0), 2);
            }
        }

        $availablePoints = 0;
        $pendingPoints = 0;
        $pointsPerTry = 10;
        try {
            $availablePoints = $this->loyaltyService->balance($customerId);
            $pendingPoints = $this->loyaltyService->pendingBalance($customerId);
            if (method_exists($this->loyaltyService, 'pointsPerTry')) {
                $pointsPerTry = max(1, (int) $this->loyaltyService->pointsPerTry());
            }
        } catch (\Throwable $e) {
            // Sadakat tabloları yoksa 0 döner
        }

        $coupons = collect();
        if (Schema::hasTable('coupon_lines') && Schema::hasTable('coupons')) {
            $coupons = DB::table('coupon_lines')
                ->join('coupons', 'coupons.id', '=', 'coupon_lines.coupon_id')
                ->where('coupon_lines.status', 1)
                ->where('coupons.status', 1)
                ->where(function ($q) use ($customerId) {
                    $q->whereNull('coupon_lines.customer_id')
                        ->orWhere('coupon_lines.customer_id', 0)
                        ->orWhere('coupon_lines.customer_id', $customerId);
                })
                ->where(function ($q) use ($now) {
                    $q->whereNull('coupon_lines.start_date')
                        ->orWhere('coupon_lines.start_date', '<=', $now);
                })
                ->where(function ($q) use ($now) {
                    $q->whereNull('coupon_lines.end_date')
                        ->orWhere('coupon_lines.end_date', '>=', $now);
                })
                ->where(function ($q) {
                    $q->whereNull('coupon_lines.usage_limit')
                        ->orWhere('coupon_lines.usage_limit', '<=', 0)
                        ->orWhereColumn('coupon_lines.usage_count', '<', 'coupon_lines.usage_limit');
                })
                ->orderByRaw('CASE WHEN coupon_lines.customer_id = ? THEN 0 ELSE 1 END', [$customerId])
                ->orderBy('coupon_lines.end_date')
                ->limit(4)
                ->get([
                    'coupon_lines.id',
                    'coupon_lines.coupon_code',
                    'coupon_lines.discount_type',
                    'coupon_lines.discount',
                    'coupon_lines.min_order_value',
                    'coupon_lines.end_date',
                    'coupon_lines.customer_id',
                    'coupons.title',
                ])
                ->map(fn ($c) => [
                    'id' => (int) $c->id,
                    'code' => (string) $c->coupon_code,
                    'title' => (string) ($c->title ?: $c->coupon_code),
                    'discount_type' => (string) $c->discount_type,
                    'discount' => (float) $c->discount,
                    'min_order_value' => (float) ($c->min_order_value ?? 0),
                    'end_date' => $c->end_date ? Carbon::parse($c->end_date)->toDateString() : null,
                    'is_personal' => (int) ($c->customer_id ?? 0) === $customerId,
                ])
                ->values();
        }

        // 4. Favoriler ve İzin Kontrollü Kişisel Alışveriş Asistanı Önerileri
        $wishlistProductIds = Schema::hasTable('wishlists')
            ? DB::table('wishlists')
                ->where('customer_id', $customerId)
                ->orderByDesc('created_at')
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->values()
            : collect();

        $personalizationEnabled = $customer->personalization_enabled !== false && (int) ($customer->personalization_enabled ?? 1) === 1;
        $marketingConsent = (bool) ($customer->marketing_consent ?? false);

        $recommendations = [];
        $recommendationReason = null;
        if ($personalizationEnabled) {
            [$recommendations, $recommendationReason] = $this->resolvePersonalizedRecommendations(
                $customerId,
                $wishlistProductIds->all(),
                $request
            );
        }

        // 5. Güvenli Alıcı ↔ Satıcı Hesap Geçişi (Başvuru tek başına yetki vermez!)
        $sellerBridge = $this->resolveSellerBridge($customer);

        return response()->json([
            'status' => true,
            'customer' => [
                'id' => $customerId,
                'first_name' => (string) ($customer->first_name ?? ''),
                'last_name' => (string) ($customer->last_name ?? ''),
                'email' => (string) ($customer->email ?? ''),
                'email_verified' => (bool) ($customer->email_verified ?? false),
            ],
            'preferences' => [
                'personalization_enabled' => $personalizationEnabled,
                'marketing_consent' => $marketingConsent,
                'updated_at' => $customer->personalization_updated_at
                    ? Carbon::parse($customer->personalization_updated_at)->toIso8601String()
                    : null,
            ],
            'orders_summary' => [
                'total' => $totalOrders,
                'active' => $activeOrders,
                'delivered' => $deliveredOrders,
                'pending_refunds' => $pendingRefunds,
                'recent' => $recentOrders,
            ],
            'support_summary' => [
                'open_tickets' => $openTicketsCount,
            ],
            'financial_assets' => [
                'wallet' => [
                    'kind' => 'cash_balance',
                    'label' => 'Gerçek Cüzdan Bakiyesi',
                    'balance' => $walletBalance,
                    'earnings' => $walletEarnings,
                    'withdrawn' => $walletWithdrawn,
                    'currency' => 'TRY',
                ],
                'loyalty' => [
                    'kind' => 'loyalty_points',
                    'label' => 'Sadakat Puanı',
                    'available_points' => $availablePoints,
                    'pending_points' => $pendingPoints,
                    'estimated_try_value' => round($availablePoints / $pointsPerTry, 2),
                ],
                'coupons' => [
                    'kind' => 'discount_coupons',
                    'count' => $coupons->count(),
                    'items' => $coupons,
                ],
            ],
            'wishlist_count' => $wishlistProductIds->count(),
            'recommendations' => $recommendations,
            'recommendation_reason' => $recommendationReason,
            'seller_bridge' => $sellerBridge,
        ]);
    }

    /**
     * PATCH /api/v1/customer/account-hub/preferences
     * Kişiselleştirme ve pazarlama iznini birbirinden bağımsız olarak günceller (KVKK).
     */
    public function updatePreferences(Request $request): JsonResponse
    {
        $customer = auth('api_customer')->user();
        if (! $customer) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $validator = Validator::make($request->all(), [
            'personalization_enabled' => ['sometimes', 'boolean'],
            'marketing_consent' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'errors' => $validator->errors()], 422);
        }

        $updates = ['personalization_updated_at' => now()];
        if ($request->has('personalization_enabled')) {
            $updates['personalization_enabled'] = $request->boolean('personalization_enabled');
        }
        if ($request->has('marketing_consent')) {
            $updates['marketing_consent'] = $request->boolean('marketing_consent');
        }

        $customer->update($updates);
        $customer->refresh();

        return response()->json([
            'status' => true,
            'message' => 'Gizlilik ve kişiselleştirme tercihleriniz güncellendi.',
            'preferences' => [
                'personalization_enabled' => (bool) ($customer->personalization_enabled ?? true),
                'marketing_consent' => (bool) ($customer->marketing_consent ?? false),
                'updated_at' => $customer->personalization_updated_at
                    ? Carbon::parse($customer->personalization_updated_at)->toIso8601String()
                    : null,
            ],
        ]);
    }

    /**
     * Aynı doğrulanmış e-posta üzerinden alıcı-satıcı geçiş durumunu güvenli olarak çözer.
     * Satıcı başvurusu bekleyen kullanıcıya asla satıcı panel yetkisi verilmez;
     * yalnızca onaylı hesap + aktif mağaza durumunda doğrudan satıcı paneli geçişi açılır.
     *
     * @return array<string, mixed>
     */
    private function resolveSellerBridge(object $customer): array
    {
        $email = strtolower(trim((string) ($customer->email ?? '')));
        $sellerPanelUrl = 'https://panel.sportoonline.com/tr/seller/signin';

        if ($email === '' || ! Schema::hasTable('users')) {
            return [
                'state' => 'none',
                'can_access_seller_panel' => false,
                'seller_panel_url' => null,
                'application' => null,
                'stores' => [],
            ];
        }

        $sellerUser = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('activity_scope', 'store_level')
            ->first(['id', 'status', 'email']);

        if (! $sellerUser) {
            return [
                'state' => 'none',
                'can_access_seller_panel' => false,
                'seller_panel_url' => null,
                'application' => null,
                'stores' => [],
            ];
        }

        $application = Schema::hasTable('seller_applications')
            ? SellerApplication::where('user_id', $sellerUser->id)->latest()->first()
            : null;

        $activeStores = Schema::hasTable('stores')
            ? Store::where('store_seller_id', $sellerUser->id)
                ->where('status', 1)
                ->get(['id', 'name', 'slug'])
                ->map(fn ($s) => [
                    'id' => (int) $s->id,
                    'name' => (string) $s->name,
                    'slug' => (string) ($s->slug ?? ''),
                ])
                ->values()
                ->all()
            : [];

        $isApprovedUser = (int) $sellerUser->status === 1;
        $isApprovedApp = ! $application || (int) $application->status === SellerApplication::STATUS_APPROVED;

        $serializedApp = $application ? [
            'tracking_code' => $application->tracking_code,
            'status' => (int) $application->status,
            'status_key' => $application->statusKey(),
            'status_label' => $application->statusLabel(),
            'company_name' => $application->company_name,
            'admin_note' => $application->admin_note, // internal_note ASLA döndürülmez
            'missing_docs_list' => $application->missing_docs_list ?? [],
            'can_resubmit' => (int) $application->status === SellerApplication::STATUS_MISSING_DOCS,
            'masked_iban' => $application->maskedIban(),
        ] : null;

        if ($isApprovedUser && $isApprovedApp && ! empty($activeStores)) {
            return [
                'state' => 'active_seller',
                'can_access_seller_panel' => true,
                'seller_panel_url' => $sellerPanelUrl,
                'application' => $serializedApp,
                'stores' => $activeStores,
            ];
        }

        if ($isApprovedUser && $isApprovedApp) {
            return [
                'state' => 'approved_no_store',
                'can_access_seller_panel' => true,
                'seller_panel_url' => $sellerPanelUrl,
                'application' => $serializedApp,
                'stores' => [],
            ];
        }

        return [
            'state' => 'application_in_progress',
            'can_access_seller_panel' => false,
            'seller_panel_url' => null,
            'application' => $serializedApp,
            'stores' => [],
        ];
    }

    /**
     * @param  array<int, int>  $wishlistProductIds
     * @return array{0: array<int, mixed>, 1: ?string}
     */
    private function resolvePersonalizedRecommendations(
        int $customerId,
        array $wishlistProductIds,
        Request $request
    ): array {
        if (! Schema::hasTable('products') || ! Schema::hasTable('order_details')) {
            return [[], null];
        }

        $orderedProductIds = DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->join('order_masters', 'order_masters.id', '=', 'orders.order_master_id')
            ->where('order_masters.customer_id', $customerId)
            ->orderByDesc('order_details.id')
            ->limit(20)
            ->pluck('order_details.product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $seedIds = array_values(array_unique(array_merge($wishlistProductIds, $orderedProductIds)));
        if (empty($seedIds)) {
            return [[], null];
        }

        $interestCategoryIds = DB::table('products')
            ->whereIn('id', $seedIds)
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(3)
            ->pluck('category_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (empty($interestCategoryIds)) {
            return [[], null];
        }

        $recommended = Product::query()
            ->with(['variants', 'store', 'category'])
            ->where('status', 'approved')
            ->whereNull('deleted_at')
            ->whereIn('category_id', $interestCategoryIds)
            ->whereNotIn('id', $seedIds)
            ->whereHas('variants', function ($q) {
                $q->where('status', 1)->where('stock_quantity', '>', 0);
            })
            ->orderByDesc('order_count')
            ->limit(6)
            ->get();

        if ($recommended->isEmpty()) {
            return [[], null];
        }

        $items = ProductPublicResource::collection($recommended)->resolve($request);

        return [$items, 'Geçmiş sipariş ve favori kategorilerinize göre stoktaki ürünlerden önerildi.'];
    }
}
