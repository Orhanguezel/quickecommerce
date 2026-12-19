<?php

namespace App\Services\Promotion;

use App\Models\CouponLine;
use App\Services\AbandonedCartRecoveryOffer;
use Illuminate\Support\Facades\DB;

/**
 * Single canonical rule engine for coupon eligibility, combination/stacking
 * policy, and funding governance across cart preview (checkCoupon) and
 * order creation (applyCoupon / OrderService).
 */
class PromotionEligibilityService
{
    public const FUNDING_SOURCES = ['platform', 'seller', 'co_funded', 'brand'];

    /**
     * Evaluate whether a coupon can be applied to the given order amount/context.
     *
     * @return array{
     *   success: bool,
     *   http_status?: int,
     *   message?: string,
     *   coupon_code?: string,
     *   coupon_title?: string,
     *   coupon_type?: string,
     *   discount_rate?: float,
     *   discount_amount?: float,
     *   final_order_amount?: float,
     *   funding_source?: string,
     *   stackable?: bool,
     *   coupon_line?: CouponLine
     * }
     */
    public function evaluateCoupon(
        string $couponCode,
        float $orderAmount,
        ?int $customerId = null,
        bool $hasDiscountedItems = false,
        bool $lockForUpdate = false,
    ): array {
        $couponCode = trim($couponCode);

        $query = CouponLine::with('coupon')
            ->where('coupon_code', $couponCode)
            ->where('coupon_code', '<>', AbandonedCartRecoveryOffer::LEGACY_CODE);

        if ($lockForUpdate && DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $coupon = $query->first();

        if (! $coupon) {
            return [
                'success' => false,
                'http_status' => 404,
                'message' => __('messages.coupon_not_found'),
            ];
        }

        // Personal coupon ownership check
        if ($coupon->customer_id !== null && (int) $coupon->customer_id !== (int) $customerId) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => __('messages.coupon_does_not_belong'),
            ];
        }

        // Active line and active parent campaign check
        if ($coupon->status != 1 || $coupon->coupon?->status != 1) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => __('messages.coupon_inactive'),
            ];
        }

        // Schedule window check
        if ($coupon->start_date && $coupon->start_date > now()) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => __('messages.coupon_inactive'),
            ];
        }

        if ($coupon->end_date && $coupon->end_date < now()) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => __('messages.coupon_expired'),
            ];
        }

        // Usage limit check (NULL = unlimited)
        if ($coupon->usage_limit !== null && $coupon->usage_limit <= 0) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => __('messages.coupon_limit_reached'),
            ];
        }

        // Single-use per customer check (e.g., configured one-time codes)
        if (function_exists('couponUsedByCustomer') && couponUsedByCustomer($couponCode, $customerId)) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => __('messages.coupon_already_used'),
            ];
        }

        // Combination / stacking policy: non-stackable coupons cannot combine with flash/discounted items
        $stackable = (bool) ($coupon->coupon?->stackable ?? false);
        if ($hasDiscountedItems && ! $stackable) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => 'Bu kupon flaş fırsat veya indirimli ürünlerle birleştirilemez.',
            ];
        }

        // Minimum order amount check
        if ($orderAmount < (float) $coupon->min_order_value) {
            return [
                'success' => false,
                'http_status' => 422,
                'message' => __('messages.coupon_min_order_amount', ['amount' => $coupon->min_order_value]),
            ];
        }

        if ($coupon->discount_type === 'percentage') {
            $discountAmount = ($orderAmount / 100) * (float) $coupon->discount;
        } elseif ($coupon->discount_type === 'amount') {
            $discountAmount = (float) $coupon->discount;
        } else {
            return [
                'success' => false,
                'http_status' => 500,
                'message' => __('messages.something_wrong'),
            ];
        }

        // Max discount cap (>0 means active cap)
        if ((float) ($coupon->max_discount ?? 0) > 0 && $discountAmount > (float) $coupon->max_discount) {
            $discountAmount = (float) $coupon->max_discount;
        }

        // Never allow discount to exceed order total
        $discountAmount = min($discountAmount, $orderAmount);
        $finalOrderAmount = max(0.0, $orderAmount - $discountAmount);

        $fundingSource = (string) ($coupon->coupon?->funding_source ?: 'platform');
        if (! in_array($fundingSource, self::FUNDING_SOURCES, true)) {
            $fundingSource = 'platform';
        }

        return [
            'success' => true,
            'http_status' => 200,
            'coupon_code' => (string) $coupon->coupon_code,
            'coupon_title' => (string) ($coupon->coupon?->title ?? $coupon->coupon_code),
            'coupon_type' => (string) $coupon->discount_type,
            'discount_rate' => (float) $coupon->discount,
            'discount_amount' => round($discountAmount, 2),
            'final_order_amount' => round($finalOrderAmount, 2),
            'funding_source' => $fundingSource,
            'stackable' => $stackable,
            'coupon_line' => $coupon,
        ];
    }

    /**
     * Check whether any of the given product IDs currently carry an active flash sale
     * or discounted special price.
     *
     * @param  array<int>  $productIds
     */
    public function hasActiveDiscountedProducts(array $productIds): bool
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids === []) {
            return false;
        }

        $now = now();

        $inFlashSale = DB::table('flash_sale_products')
            ->join('flash_sales', 'flash_sales.id', '=', 'flash_sale_products.flash_sale_id')
            ->whereIn('flash_sale_products.product_id', $ids)
            ->where('flash_sales.status', 1)
            ->where('flash_sales.start_time', '<=', $now)
            ->where('flash_sales.end_time', '>=', $now)
            ->exists();

        if ($inFlashSale) {
            return true;
        }

        return DB::table('product_variants')
            ->whereIn('product_id', $ids)
            ->where('status', 1)
            ->whereNotNull('special_price')
            ->where('special_price', '>', 0)
            ->whereColumn('special_price', '<', 'price')
            ->exists();
    }
}
