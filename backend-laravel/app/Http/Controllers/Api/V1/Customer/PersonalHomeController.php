<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Controller;
use App\Http\Resources\Product\ProductPublicResource;
use App\Models\Order;
use App\Models\Product;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PersonalHomeController extends Controller
{
    public function __construct(
        private LoyaltyService $loyaltyService,
    ) {}

    /**
     * Authenticated-only personal homepage summary (KVKK minimal PII, never cached publicly).
     */
    public function summary(Request $request): JsonResponse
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

        // 1. Latest non-test order & active order count
        $latestOrderRow = Order::query()
            ->join('order_masters', 'order_masters.id', '=', 'orders.order_master_id')
            ->where('order_masters.customer_id', $customerId)
            ->where(function ($q) {
                $q->whereNull('order_masters.is_test')->orWhere('order_masters.is_test', 0);
            })
            ->orderByDesc('orders.created_at')
            ->select([
                'orders.id',
                'orders.invoice_number',
                'orders.status',
                'orders.payment_status',
                'orders.order_amount',
                'orders.created_at',
            ])
            ->first();

        $activeOrderCount = (int) Order::query()
            ->join('order_masters', 'order_masters.id', '=', 'orders.order_master_id')
            ->where('order_masters.customer_id', $customerId)
            ->where(function ($q) {
                $q->whereNull('order_masters.is_test')->orWhere('order_masters.is_test', 0);
            })
            ->whereIn('orders.status', ['pending', 'confirmed', 'processing', 'shipped'])
            ->count();

        $latestOrder = $latestOrderRow ? [
            'id' => (int) $latestOrderRow->id,
            'invoice_number' => (string) $latestOrderRow->invoice_number,
            'status' => (string) $latestOrderRow->status,
            'status_label' => $statusLabels[$latestOrderRow->status] ?? (string) $latestOrderRow->status,
            'order_amount' => round((float) $latestOrderRow->order_amount, 2),
            'created_at' => $latestOrderRow->created_at ? Carbon::parse($latestOrderRow->created_at)->toIso8601String() : null,
        ] : null;

        // 2. Wishlist count & wishlist product IDs
        $wishlistProductIds = DB::table('wishlists')
            ->where('customer_id', $customerId)
            ->orderByDesc('created_at')
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->values();
        $wishlistCount = $wishlistProductIds->count();

        // 3. Loyalty points via canonical LoyaltyService
        $availablePoints = $this->loyaltyService->balance($customerId);
        $pendingPoints = $this->loyaltyService->pendingBalance($customerId);

        // 4. Active usable coupons (personal + public)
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
            ->limit(6)
            ->get([
                'coupon_lines.id',
                'coupon_lines.coupon_code',
                'coupon_lines.discount_type',
                'coupon_lines.discount',
                'coupon_lines.min_order_value',
                'coupon_lines.max_discount',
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
                'max_discount' => $c->max_discount !== null ? (float) $c->max_discount : null,
                'end_date' => $c->end_date ? Carbon::parse($c->end_date)->toDateString() : null,
                'is_personal' => (int) ($c->customer_id ?? 0) === $customerId,
            ])
            ->values();

        // 5. Real category-interest recommendations (wishlist + past order categories)
        $orderedProductIds = DB::table('order_details')
            ->join('orders', 'orders.id', '=', 'order_details.order_id')
            ->join('order_masters', 'order_masters.id', '=', 'orders.order_master_id')
            ->where('order_masters.customer_id', $customerId)
            ->orderByDesc('order_details.id')
            ->limit(25)
            ->pluck('order_details.product_id')
            ->map(fn ($id) => (int) $id)
            ->values();

        $seedProductIds = $wishlistProductIds->merge($orderedProductIds)->unique()->take(30)->all();
        $interestCategoryIds = [];
        $interestCategories = [];

        if (! empty($seedProductIds)) {
            $interestCategoryIds = DB::table('products')
                ->whereIn('id', $seedProductIds)
                ->whereNotNull('category_id')
                ->groupBy('category_id')
                ->orderByRaw('COUNT(*) DESC')
                ->limit(4)
                ->pluck('category_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (! empty($interestCategoryIds)) {
                $interestCategories = DB::table('product_category')
                    ->whereIn('id', $interestCategoryIds)
                    ->where('status', 1)
                    ->limit(3)
                    ->get(['id', 'category_name', 'category_slug'])
                    ->map(fn ($cat) => [
                        'id' => (int) $cat->id,
                        'name' => (string) $cat->category_name,
                        'slug' => (string) $cat->category_slug,
                    ])
                    ->values()
                    ->all();
            }
        }

        $recQuery = Product::query()
            ->publiclySellable()
            ->with([
                'category',
                'store',
                'brand',
                'related_translations',
                'variants' => function ($q) {
                    $q->publiclySellable();
                },
            ]);

        if (! empty($interestCategoryIds)) {
            $recQuery->whereIn('category_id', $interestCategoryIds);
            if (! empty($orderedProductIds->all())) {
                $recQuery->whereNotIn('id', $orderedProductIds->all());
            }
            $recQuery->orderByDesc('order_count')->orderByDesc('is_featured');
        } else {
            $recQuery->orderByDesc('is_featured')->orderByDesc('order_count');
        }

        $recommendedProducts = $recQuery->limit(8)->get();

        // Fallback if exclusion left fewer than 4 items
        if ($recommendedProducts->count() < 4 && ! empty($interestCategoryIds)) {
            $fallback = Product::query()
                ->publiclySellable()
                ->whereNotIn('id', $recommendedProducts->pluck('id')->all())
                ->with([
                    'category',
                    'store',
                    'brand',
                    'related_translations',
                    'variants' => fn ($q) => $q->publiclySellable(),
                ])
                ->orderByDesc('is_featured')
                ->orderByDesc('order_count')
                ->limit(8 - $recommendedProducts->count())
                ->get();
            $recommendedProducts = $recommendedProducts->merge($fallback);
        }

        $greetingName = trim((string) ($customer->first_name ?? ''));
        if ($greetingName === '') {
            $greetingName = 'Sporcu';
        }

        return response()->json([
            'status' => true,
            'data' => [
                'greeting_name' => $greetingName,
                'latest_order' => $latestOrder,
                'active_order_count' => $activeOrderCount,
                'wishlist_count' => $wishlistCount,
                'loyalty' => [
                    'enabled' => $this->loyaltyService->enabled(),
                    'available_points' => $availablePoints,
                    'pending_points' => $pendingPoints,
                ],
                'coupons' => $coupons,
                'interest_categories' => $interestCategories,
                'recommended_products' => ProductPublicResource::collection($recommendedProducts),
            ],
        ], 200, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'Vary' => 'Authorization',
        ]);
    }
}
