<?php

namespace App\Services;

use App\Models\AbandonedCart;
use App\Models\CouponLine;

class AbandonedCartRecoveryOffer
{
    public const LEGACY_CODE = 'AYRILMA5';
    public const PREFIX = 'GERI5-';

    public function forThirdReminder(AbandonedCart $cart): ?CouponLine
    {
        if (! $cart->customer_id || ! $cart->second_reminded_at
            || strtoupper($cart->currency_code ?? 'TRY') !== 'TRY'
            || couponUsedByCustomer(self::LEGACY_CODE, $cart->customer_id)) {
            return null;
        }

        $campaign = CouponLine::with('coupon')->where('coupon_code', self::LEGACY_CODE)->first();
        if ($campaign?->coupon?->status != 1) {
            return null;
        }

        $hash = hash_hmac('sha256', 'abandoned-cart-offer:' . $cart->customer_id, config('app.key'));
        $code = self::PREFIX . strtoupper(substr($hash, 0, 20));
        $issued = CouponLine::firstOrCreate(['coupon_code' => $code], [
            'coupon_id' => $campaign->coupon_id,
            'customer_id' => $cart->customer_id,
            'discount_type' => 'percentage',
            'discount' => 5,
            'min_order_value' => $campaign->min_order_value,
            'max_discount' => $campaign->max_discount,
            'usage_limit' => 1,
            'usage_count' => 0,
            'start_date' => now(),
            'end_date' => now()->addDays(7),
            'status' => 1,
        ]);

        if ((int) $issued->customer_id !== (int) $cart->customer_id || $issued->status != 1
            || (int) $issued->usage_limit !== 1
            || $issued->end_date?->isPast()
            || $issued->created_at->lt($cart->second_reminded_at)) {
            return null;
        }

        return $issued;
    }
}
