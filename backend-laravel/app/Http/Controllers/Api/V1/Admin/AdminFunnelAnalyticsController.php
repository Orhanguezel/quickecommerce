<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Controller;
use App\Models\FunnelEvent;
use App\Models\ExperimentAssignment;
use App\Models\Experiment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Admin-facing aggregation endpoints for the funnel & recommendation
 * analytics dashboard. All queries scoped by a rolling window (default 30d).
 */
class AdminFunnelAnalyticsController extends Controller
{
    /** GET /v1/admin/analytics/overview?days=30 */
    public function overview(Request $request): JsonResponse
    {
        $days = $this->windowDays($request);
        $since = Carbon::now()->subDays($days);

        $base = FunnelEvent::query()->where('funnel_events.created_at', '>=', $since);
        $human = (clone $base)->where('funnel_events.is_bot', false);

        $eventCounts = (clone $human)
            ->select('event', DB::raw('COUNT(*) as total'))
            ->groupBy('event')
            ->pluck('total', 'event');

        $uniqueEventCounts = (clone $human)
            ->select('event', DB::raw('COUNT(DISTINCT subject) as total'))
            ->groupBy('event')
            ->pluck('total', 'event');

        $orderStats = $this->orderStats($since);

        $topPages = (clone $human)
            ->where('event', 'page_view')
            ->whereNotNull('path')
            ->select(
                'path',
                DB::raw('COUNT(*) as views'),
                DB::raw('COUNT(DISTINCT COALESCE(session_id, subject)) as sessions')
            )
            ->groupBy('path')
            ->orderByDesc('views')
            ->limit(10)
            ->get();

        $topProducts = (clone $human)
            ->whereIn('funnel_events.event', ['product_view', 'product_click', 'add_to_cart'])
            ->whereNotNull('funnel_events.product_id')
            ->leftJoin('products', 'products.id', '=', 'funnel_events.product_id')
            ->select(
                'funnel_events.product_id',
                DB::raw('MAX(products.name) as product_name'),
                DB::raw("SUM(CASE WHEN funnel_events.event = 'product_view' THEN 1 ELSE 0 END) as views"),
                DB::raw("SUM(CASE WHEN funnel_events.event = 'product_click' THEN 1 ELSE 0 END) as clicks"),
                DB::raw("SUM(CASE WHEN funnel_events.event = 'add_to_cart' THEN 1 ELSE 0 END) as add_to_carts")
            )
            ->groupBy('funnel_events.product_id')
            ->orderByDesc('views')
            ->limit(10)
            ->get();

        $topSearches = (clone $human)
            ->where('event', 'search')
            ->select(DB::raw("JSON_UNQUOTE(JSON_EXTRACT(meta, '$.query')) as query"), DB::raw('COUNT(*) as searches'))
            ->groupBy('query')
            ->havingRaw('query IS NOT NULL AND query != ""')
            ->orderByDesc('searches')
            ->limit(10)
            ->get();

        $utmCampaigns = (clone $human)
            ->where(function ($q) {
                $q->whereNotNull('utm_source')->orWhereNotNull('utm_campaign');
            })
            ->select('utm_source', 'utm_medium', 'utm_campaign', DB::raw('COUNT(*) as events'))
            ->groupBy('utm_source', 'utm_medium', 'utm_campaign')
            ->orderByDesc('events')
            ->limit(10)
            ->get();

        $devices = (clone $human)
            ->select('device_type', DB::raw('COUNT(DISTINCT COALESCE(session_id, subject)) as sessions'))
            ->groupBy('device_type')
            ->orderByDesc('sessions')
            ->get();

        $recentEvents = (clone $base)
            ->select('event', 'subject', 'visitor_id', 'session_id', 'ip_address', 'path', 'product_id', 'amount', 'is_bot', 'device_type', 'browser', 'os', 'created_at')
            ->latest('funnel_events.created_at')
            ->limit(25)
            ->get();

        return response()->json([
            'status' => true,
            'data' => [
                'window_days' => $days,
                'summary' => [
                    'events' => (int) (clone $base)->count(),
                    'human_events' => (int) (clone $human)->count(),
                    'bot_events' => (int) (clone $base)->where('funnel_events.is_bot', true)->count(),
                    'visitors' => (int) (clone $human)->distinct('visitor_id')->whereNotNull('visitor_id')->count('visitor_id'),
                    'sessions' => (int) (clone $human)->distinct('session_id')->whereNotNull('session_id')->count('session_id'),
                    'page_views' => (int) ($eventCounts['page_view'] ?? 0),
                    'product_views' => (int) ($eventCounts['product_view'] ?? 0),
                    'product_clicks' => (int) ($eventCounts['product_click'] ?? 0),
                    'add_to_carts' => (int) ($uniqueEventCounts['add_to_cart'] ?? 0),
                    'checkout_starts' => (int) ($uniqueEventCounts['checkout_start'] ?? 0),
                    'orders' => (int) $orderStats->orders,
                    'payments' => (int) $orderStats->payments,
                ],
                'top_pages' => $topPages,
                'top_products' => $topProducts,
                'top_searches' => $topSearches,
                'utm_campaigns' => $utmCampaigns,
                'devices' => $devices,
                'recent_events' => $recentEvents,
            ],
        ]);
    }

    /** GET /v1/admin/analytics/funnel?days=30 */
    public function funnel(Request $request): JsonResponse
    {
        $days = $this->windowDays($request);
        $since = Carbon::now()->subDays($days);

        $subjectStages = FunnelEvent::query()
            ->where('occurred_at', '>=', $since)
            ->where('is_bot', false)
            ->select('subject', 'device_type')
            ->selectRaw("MAX(event = 'page_view') as page_view")
            ->selectRaw("MAX(event = 'product_view') as product_view")
            ->selectRaw("MAX(event = 'product_click') as product_click")
            ->selectRaw("MAX(event = 'add_to_cart') as add_to_cart")
            ->selectRaw("MAX(event = 'cart_view') as cart_view")
            ->selectRaw("MAX(event = 'checkout_start') as checkout_start")
            ->groupBy('subject', 'device_type');

        $stageCounts = DB::query()
            ->fromSub((clone $subjectStages), 'stages')
            ->selectRaw('SUM(page_view) as page_view')
            ->selectRaw('SUM(product_view) as product_view')
            ->selectRaw('SUM(product_click) as product_click')
            ->selectRaw('SUM(add_to_cart) as add_to_cart')
            ->selectRaw('SUM(cart_view) as cart_view')
            ->selectRaw('SUM(checkout_start) as checkout_start')
            ->selectRaw('SUM(product_view AND add_to_cart) as view_to_cart')
            ->selectRaw('SUM(add_to_cart AND checkout_start) as cart_to_checkout')
            ->first();
        $deviceFunnel = DB::query()
            ->fromSub((clone $subjectStages), 'stages')
            ->selectRaw("COALESCE(device_type, 'unknown') as device_type")
            ->selectRaw('SUM(product_view) as product_view')
            ->selectRaw('SUM(add_to_cart) as add_to_cart')
            ->selectRaw('SUM(checkout_start) as checkout_start')
            ->groupBy('device_type')
            ->orderByDesc('product_view')
            ->get();

        $orderStats = $this->orderStats($since);

        $funnel = [
            'page_view'          => (int) ($stageCounts->page_view ?? 0),
            'product_view'       => (int) ($stageCounts->product_view ?? 0),
            'product_click'      => (int) ($stageCounts->product_click ?? 0),
            'add_to_cart'        => (int) ($stageCounts->add_to_cart ?? 0),
            'cart_view'          => (int) ($stageCounts->cart_view ?? 0),
            'checkout_start'     => (int) ($stageCounts->checkout_start ?? 0),
            'order_created'      => (int) $orderStats->orders,
            'payment_success'    => (int) $orderStats->payments,
        ];
        $verifiedPaymentEvents = FunnelEvent::query()
            ->where('occurred_at', '>=', $since)
            ->where('event', 'payment_success')
            ->where('is_bot', false)
            ->whereNotNull('order_id')
            ->distinct('order_id')
            ->count('order_id');

        // Conversion between sequential stages
        $rate = fn ($num, $den) => $den > 0 ? round(($num / $den) * 100, 2) : 0.0;

        return response()->json([
            'status' => true,
            'data' => [
                'window_days' => $days,
                'funnel'      => $funnel,
                'rates'       => [
                    'view_to_cart'       => $rate((int) ($stageCounts->view_to_cart ?? 0), $funnel['product_view']),
                    'cart_to_checkout'   => $rate((int) ($stageCounts->cart_to_checkout ?? 0), $funnel['add_to_cart']),
                    'checkout_to_order'  => $rate($funnel['payment_success'],  $funnel['checkout_start']),
                    'end_to_end'         => $rate($funnel['payment_success'],  $funnel['product_view']),
                ],
                'device_funnel' => $deviceFunnel,
                'measurement' => [
                    'database_payments' => (int) $orderStats->payments,
                    'verified_payment_events' => $verifiedPaymentEvents,
                    'first_party_event_coverage_pct' => $rate($verifiedPaymentEvents, (int) $orderStats->payments),
                    'attributed_paid_orders' => (int) ($orderStats->attributed_payments ?? 0),
                    'order_attribution_coverage_pct' => $rate((int) ($orderStats->attributed_payments ?? 0), (int) $orderStats->payments),
                ],
            ],
        ]);
    }

    private function orderStats(Carbon $since): object
    {
        return DB::table('order_masters as om')
            ->join('orders as o', 'o.order_master_id', '=', 'om.id')
            ->where('om.created_at', '>=', $since)
            ->where('om.is_test', false)
            ->where('o.order_type', '!=', 'pos')
            ->selectRaw('COUNT(DISTINCT om.id) as orders')
            ->selectRaw("COUNT(DISTINCT CASE WHEN om.payment_status = 'paid' THEN om.id END) as payments")
            ->selectRaw("COUNT(DISTINCT CASE WHEN om.payment_status = 'paid' AND (om.utm_source IS NOT NULL OR om.referrer IS NOT NULL OR om.landing_page IS NOT NULL) THEN om.id END) as attributed_payments")
            ->first();
    }

    /** GET /v1/admin/analytics/recommendation-ctr?days=30 */
    public function recommendationCtr(Request $request): JsonResponse
    {
        $days = $this->windowDays($request);
        $since = Carbon::now()->subDays($days);

        $rows = FunnelEvent::query()
            ->where('occurred_at', '>=', $since)
            ->where('is_bot', false)
            ->whereIn('event', [
                'recommendation_view',
                'recommendation_click',
                'recommendation_add',
            ])
            ->whereNotNull('block_type')
            ->select('block_type', 'event', DB::raw('COUNT(*) as count'))
            ->groupBy('block_type', 'event')
            ->get();

        $byBlock = [];
        foreach ($rows as $row) {
            $byBlock[$row->block_type] ??= ['shown' => 0, 'clicked' => 0, 'added' => 0];
            $key = match ($row->event) {
                'recommendation_view' => 'shown',
                'recommendation_click' => 'clicked',
                'recommendation_add' => 'added',
                default => str_replace('recommendation_', '', $row->event),
            };
            $byBlock[$row->block_type][$key] = (int) $row->count;
        }

        $out = [];
        foreach ($byBlock as $type => $counts) {
            $shown = (int) ($counts['shown'] ?? 0);
            $clicked = (int) ($counts['clicked'] ?? 0);
            $added = (int) ($counts['added'] ?? 0);
            $out[] = [
                'block_type' => $type,
                'shown'      => $shown,
                'clicked'    => $clicked,
                'added'      => $added,
                'ctr_pct'    => $shown > 0 ? round(($clicked / $shown) * 100, 2) : 0.0,
                'atc_pct'    => $clicked > 0 ? round(($added / $clicked) * 100, 2) : 0.0,
            ];
        }

        // Sort by total impressions desc so busy blocks appear first.
        usort($out, fn ($a, $b) => $b['shown'] <=> $a['shown']);

        return response()->json([
            'status' => true,
            'data'   => [
                'window_days' => $days,
                'blocks'      => $out,
            ],
        ]);
    }

    /** GET /v1/admin/analytics/experiments?days=30 */
    public function experiments(Request $request): JsonResponse
    {
        $days = $this->windowDays($request);
        $since = Carbon::now()->subDays($days);

        $experiments = Experiment::query()
            ->where('status', 'running')
            ->orWhere(function ($q) use ($since) {
                $q->where('status', 'ended')->where('ended_at', '>=', $since);
            })
            ->get();

        $out = [];
        foreach ($experiments as $exp) {
            $variantStats = ExperimentAssignment::query()
                ->where('experiment_id', $exp->id)
                ->where('created_at', '>=', $since)
                ->select(
                    'variant_key',
                    DB::raw('COUNT(*) as assigned'),
                    DB::raw('COUNT(exposed_at) as exposed'),
                    DB::raw('COUNT(converted_at) as converted')
                )
                ->groupBy('variant_key')
                ->get()
                ->map(fn ($r) => [
                    'variant_key'     => $r->variant_key,
                    'assigned'        => (int) $r->assigned,
                    'exposed'         => (int) $r->exposed,
                    'converted'       => (int) $r->converted,
                    'conversion_rate' => $r->exposed > 0
                        ? round(($r->converted / $r->exposed) * 100, 2)
                        : 0.0,
                ]);

            $out[] = [
                'key'      => $exp->key,
                'name'     => $exp->name,
                'status'   => $exp->status,
                'variants' => $variantStats,
            ];
        }

        return response()->json([
            'status' => true,
            'data'   => [
                'window_days' => $days,
                'experiments' => $out,
            ],
        ]);
    }

    /** GET /v1/admin/analytics/promotions?days=30 */
    public function promotions(Request $request): JsonResponse
    {
        $days = $this->windowDays($request);
        $since = Carbon::now()->subDays($days);
        $now = Carbon::now();

        $activeCoupons = (int) DB::table('coupons')->where('status', 1)->count();
        $activeCouponLines = (int) DB::table('coupon_lines')
            ->join('coupons', 'coupons.id', '=', 'coupon_lines.coupon_id')
            ->where('coupon_lines.status', 1)
            ->where('coupons.status', 1)
            ->where(fn ($q) => $q->whereNull('coupon_lines.end_date')->orWhere('coupon_lines.end_date', '>=', $now))
            ->count();
        $activeFlashSales = (int) DB::table('flash_sales')
            ->where('status', 1)
            ->where('end_time', '>=', $now)
            ->count();
        $activeFlashProducts = (int) DB::table('flash_sale_products')
            ->join('flash_sales', 'flash_sales.id', '=', 'flash_sale_products.flash_sale_id')
            ->where('flash_sales.status', 1)
            ->where('flash_sales.end_time', '>=', $now)
            ->count();
        $activeShippingCampaigns = DB::table('shipping_campaigns')
            ->where('status', 1)
            ->get(['id', 'title', 'min_order_value']);
        $activeBundles = DB::getSchemaBuilder()->hasTable('bundles')
            ? (int) DB::table('bundles')->where('status', 1)->whereNull('deleted_at')->count()
            : 0;
        $activeBanners = (int) DB::table('banners')->where('status', 1)->count();
        $activePlacements = DB::getSchemaBuilder()->hasTable('banner_placements')
            ? (int) DB::table('banner_placements')->where('status', 1)->count()
            : 0;

        $hasFundingCol = DB::getSchemaBuilder()->hasColumn('coupons', 'funding_source');
        $hasStackableCol = DB::getSchemaBuilder()->hasColumn('coupons', 'stackable');

        $fundingBreakdown = [];
        if ($hasFundingCol) {
            $fundingRows = DB::table('coupons')
                ->where('status', 1)
                ->select(
                    'funding_source',
                    DB::raw('COUNT(*) as coupon_count'),
                    DB::raw($hasStackableCol ? 'SUM(CASE WHEN stackable = 1 THEN 1 ELSE 0 END) as stackable_count' : '0 as stackable_count')
                )
                ->groupBy('funding_source')
                ->get();
            foreach ($fundingRows as $row) {
                $fundingBreakdown[] = [
                    'funding_source' => (string) ($row->funding_source ?: 'platform'),
                    'coupon_count' => (int) $row->coupon_count,
                    'stackable_count' => (int) $row->stackable_count,
                ];
            }
        }

        // Paid non-test orders with coupons in window
        $couponCodeToFunding = $hasFundingCol
            ? DB::table('coupon_lines')
                ->join('coupons', 'coupons.id', '=', 'coupon_lines.coupon_id')
                ->pluck('coupons.funding_source', 'coupon_lines.coupon_code')
                ->toArray()
            : [];

        $couponPerf = DB::table('order_masters')
            ->where('created_at', '>=', $since)
            ->where('payment_status', 'paid')
            ->where(fn ($q) => $q->whereNull('is_test')->orWhere('is_test', 0))
            ->whereNotNull('coupon_code')
            ->where('coupon_code', '!=', '')
            ->select(
                'coupon_code',
                DB::raw('COUNT(*) as orders'),
                DB::raw('ROUND(SUM(COALESCE(paid_amount, order_amount, 0)), 2) as revenue'),
                DB::raw('ROUND(SUM(COALESCE(coupon_discount_amount_admin, 0)), 2) as total_discount')
            )
            ->groupBy('coupon_code')
            ->orderByDesc('orders')
            ->limit(25)
            ->get()
            ->map(function ($r) use ($couponCodeToFunding) {
                $rev = (float) $r->revenue;
                $disc = (float) $r->total_discount;
                $orders = (int) $r->orders;
                return [
                    'coupon_code' => (string) $r->coupon_code,
                    'orders' => $orders,
                    'revenue' => $rev,
                    'total_discount' => $disc,
                    'avg_order_value' => $orders > 0 ? round($rev / $orders, 2) : 0.0,
                    'discount_rate_pct' => ($rev + $disc) > 0 ? round(($disc / ($rev + $disc)) * 100, 2) : 0.0,
                    'funding_source' => (string) ($couponCodeToFunding[$r->coupon_code] ?? 'platform'),
                ];
            })
            ->values();

        // Human funnel events relevant to promotions & assistant
        $promoEvents = FunnelEvent::query()
            ->where('created_at', '>=', $since)
            ->where('is_bot', false)
            ->whereIn('event', [
                'coupon_view',
                'coupon_apply',
                'shipping_threshold_crossed',
                'coupon_threshold_crossed',
                'banner_impression',
                'banner_click',
                'home_section_view',
                'assistant_query',
            ])
            ->select('event', DB::raw('COUNT(*) as total'))
            ->groupBy('event')
            ->pluck('total', 'event');

        return response()->json([
            'status' => true,
            'data' => [
                'window_days' => $days,
                'inventory' => [
                    'active_coupons' => $activeCoupons,
                    'active_coupon_lines' => $activeCouponLines,
                    'active_flash_sales' => $activeFlashSales,
                    'active_flash_products' => $activeFlashProducts,
                    'active_shipping_campaigns' => $activeShippingCampaigns->count(),
                    'shipping_campaigns' => $activeShippingCampaigns,
                    'active_bundles' => $activeBundles,
                    'active_banners' => $activeBanners,
                    'active_banner_placements' => $activePlacements,
                ],
                'funding_breakdown' => $fundingBreakdown,
                'coupon_performance' => $couponPerf,
                'funnel_summary' => [
                    'coupon_view' => (int) ($promoEvents['coupon_view'] ?? 0),
                    'coupon_apply' => (int) ($promoEvents['coupon_apply'] ?? 0),
                    'shipping_threshold_crossed' => (int) ($promoEvents['shipping_threshold_crossed'] ?? 0),
                    'coupon_threshold_crossed' => (int) ($promoEvents['coupon_threshold_crossed'] ?? 0),
                    'banner_impression' => (int) ($promoEvents['banner_impression'] ?? 0),
                    'banner_click' => (int) ($promoEvents['banner_click'] ?? 0),
                    'home_section_view' => (int) ($promoEvents['home_section_view'] ?? 0),
                    'assistant_query' => (int) ($promoEvents['assistant_query'] ?? 0),
                ],
            ],
        ]);
    }

    /** GET /v1/admin/analytics/banners?days=30 */
    public function banners(Request $request): JsonResponse
    {
        $days = $this->windowDays($request);
        $since = Carbon::now()->subDays($days);

        // 1. Slot-level banner impressions & clicks
        $slotCounts = FunnelEvent::query()
            ->where('created_at', '>=', $since)
            ->where('is_bot', false)
            ->whereIn('event', ['banner_impression', 'banner_click'])
            ->whereNotNull('block_type')
            ->select(
                'block_type',
                DB::raw("SUM(CASE WHEN event = 'banner_impression' THEN 1 ELSE 0 END) as impressions"),
                DB::raw("SUM(CASE WHEN event = 'banner_click' THEN 1 ELSE 0 END) as clicks")
            )
            ->groupBy('block_type')
            ->get()
            ->keyBy('block_type');

        // Session-level attribution: sessions that clicked a banner in slot X and also added to cart / ordered
        $slotAttributedAtc = DB::table('funnel_events as bc')
            ->join('funnel_events as atc', function ($join) use ($since) {
                $join->on('atc.session_id', '=', 'bc.session_id')
                    ->where('atc.event', '=', 'add_to_cart')
                    ->where('atc.is_bot', '=', false)
                    ->where('atc.created_at', '>=', $since)
                    ->whereColumn('atc.created_at', '>=', 'bc.created_at');
            })
            ->where('bc.event', 'banner_click')
            ->where('bc.is_bot', false)
            ->where('bc.created_at', '>=', $since)
            ->whereNotNull('bc.session_id')
            ->whereNotNull('bc.block_type')
            ->select('bc.block_type', DB::raw('COUNT(DISTINCT bc.session_id) as cnt'))
            ->groupBy('bc.block_type')
            ->pluck('cnt', 'bc.block_type');

        $slotAttributedOrders = DB::table('funnel_events as bc')
            ->join('funnel_events as ord', function ($join) use ($since) {
                $join->on('ord.session_id', '=', 'bc.session_id')
                    ->whereIn('ord.event', ['order_created', 'payment_success'])
                    ->where('ord.is_bot', '=', false)
                    ->where('ord.created_at', '>=', $since)
                    ->whereColumn('ord.created_at', '>=', 'bc.created_at');
            })
            ->where('bc.event', 'banner_click')
            ->where('bc.is_bot', false)
            ->where('bc.created_at', '>=', $since)
            ->whereNotNull('bc.session_id')
            ->whereNotNull('bc.block_type')
            ->select('bc.block_type', DB::raw('COUNT(DISTINCT bc.session_id) as cnt'))
            ->groupBy('bc.block_type')
            ->pluck('cnt', 'bc.block_type');

        $placementCounts = DB::getSchemaBuilder()->hasTable('banner_placements')
            ? DB::table('banner_placements')
                ->where('status', 1)
                ->select('slot_key', DB::raw('COUNT(*) as cnt'))
                ->groupBy('slot_key')
                ->pluck('cnt', 'slot_key')
            : collect();

        $bySlot = [];
        foreach (\App\Support\BannerSlotRegistry::all() as $slot) {
            $key = $slot['key'];
            $row = $slotCounts->get($key);
            $imp = (int) ($row->impressions ?? 0);
            $clk = (int) ($row->clicks ?? 0);
            $bySlot[] = [
                'slot_key' => $key,
                'label' => $slot['label'],
                'active_placements' => (int) ($placementCounts[$key] ?? 0),
                'impressions' => $imp,
                'clicks' => $clk,
                'ctr_pct' => $imp > 0 ? round(($clk / $imp) * 100, 2) : 0.0,
                'attributed_atc' => (int) ($slotAttributedAtc[$key] ?? 0),
                'attributed_orders' => (int) ($slotAttributedOrders[$key] ?? 0),
            ];
        }

        // 2. Per-banner performance
        $bannerStats = FunnelEvent::query()
            ->where('created_at', '>=', $since)
            ->where('is_bot', false)
            ->whereIn('event', ['banner_impression', 'banner_click'])
            ->selectRaw("CAST(JSON_UNQUOTE(JSON_EXTRACT(meta, '$.banner_id')) AS UNSIGNED) as banner_id")
            ->selectRaw("SUM(CASE WHEN event = 'banner_impression' THEN 1 ELSE 0 END) as impressions")
            ->selectRaw("SUM(CASE WHEN event = 'banner_click' THEN 1 ELSE 0 END) as clicks")
            ->groupBy('banner_id')
            ->get()
            ->keyBy('banner_id');

        $banners = DB::table('banners')
            ->orderByDesc('status')
            ->orderBy('display_order')
            ->limit(50)
            ->get(['id', 'title', 'status', 'campaign_type', 'starts_at', 'ends_at']);

        $placementsByBanner = DB::getSchemaBuilder()->hasTable('banner_placements')
            ? DB::table('banner_placements')->get(['banner_id', 'slot_key'])->groupBy('banner_id')
            : collect();

        $byBanner = $banners->map(function ($b) use ($bannerStats, $placementsByBanner) {
            $stat = $bannerStats->get($b->id);
            $imp = (int) ($stat->impressions ?? 0);
            $clk = (int) ($stat->clicks ?? 0);
            $slots = ($placementsByBanner->get($b->id) ?? collect())->pluck('slot_key')->unique()->values()->all();
            return [
                'banner_id' => (int) $b->id,
                'title' => (string) $b->title,
                'status' => (int) $b->status,
                'campaign_type' => $b->campaign_type,
                'slots' => $slots,
                'impressions' => $imp,
                'clicks' => $clk,
                'ctr_pct' => $imp > 0 ? round(($clk / $imp) * 100, 2) : 0.0,
            ];
        })->values();

        // 3. Homepage section views (desktop vs mobile)
        $byHomeSection = FunnelEvent::query()
            ->where('created_at', '>=', $since)
            ->where('is_bot', false)
            ->where('event', 'home_section_view')
            ->whereNotNull('block_type')
            ->select(
                'block_type',
                DB::raw('COUNT(*) as total_views'),
                DB::raw("SUM(CASE WHEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta, '$.viewport')), device_type) = 'mobile' THEN 1 ELSE 0 END) as mobile_views"),
                DB::raw("SUM(CASE WHEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(meta, '$.viewport')), device_type) != 'mobile' THEN 1 ELSE 0 END) as desktop_views")
            )
            ->groupBy('block_type')
            ->orderByDesc('total_views')
            ->get()
            ->map(fn ($r) => [
                'section_key' => (string) $r->block_type,
                'total_views' => (int) $r->total_views,
                'desktop_views' => (int) $r->desktop_views,
                'mobile_views' => (int) $r->mobile_views,
            ])
            ->values();

        return response()->json([
            'status' => true,
            'data' => [
                'window_days' => $days,
                'by_slot' => $bySlot,
                'by_banner' => $byBanner,
                'by_home_section' => $byHomeSection,
            ],
        ]);
    }

    private function windowDays(Request $request): int
    {
        return max(1, min(90, (int) $request->query('days', 30)));
    }
}
