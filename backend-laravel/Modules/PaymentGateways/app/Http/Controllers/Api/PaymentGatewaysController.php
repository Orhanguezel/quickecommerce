<?php

namespace Modules\PaymentGateways\app\Http\Controllers\Api;

use App\Http\Controllers\Api\V1\Controller;
use Modules\PaymentGateways\app\Models\PaymentGateway;
use Modules\PaymentGateways\app\Transformers\PaymentGatewaysListPublicResource;


class PaymentGatewaysController extends Controller
{
    public function currencySettingsGet(){
        $currencies = [
            'com_site_global_currency' => com_option_get('com_site_global_currency'),
            'com_site_currency_symbol_position' => com_option_get('com_site_currency_symbol_position'),
            'com_site_comma_form_adjustment_amount' => com_option_get('com_site_comma_form_adjustment_amount'),
            'com_site_enable_disable_decimal_point' => com_option_get('com_site_enable_disable_decimal_point'),
            'com_site_space_between_amount_and_symbol' => com_option_get('com_site_space_between_amount_and_symbol'),
        ];
        return response()->json([
            'currencies_info' => $currencies,
        ]);
    }



    public function paymentGateways(){
        $query = PaymentGateway::where('status', 1);

        // In production, never expose test-mode gateways to storefront footer or checkout.
        if (app()->environment('production')) {
            $query->where(function ($builder) {
                $builder->where('is_test_mode', 0)->orWhereNull('is_test_mode');
            });
        }

        $paymentGateways = $query->get();
        return response()->json([
            'paymentGateways' => PaymentGatewaysListPublicResource::collection($paymentGateways),
        ]);
    }

}
