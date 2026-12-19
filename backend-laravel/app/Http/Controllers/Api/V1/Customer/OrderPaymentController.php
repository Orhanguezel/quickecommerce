<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class OrderPaymentController extends Controller
{
    /**
     * Güvenlik (Görev #11): Müşteri oturumu doğrudan bir siparişi "paid" olarak
     * işaretleyemez. Ödeme durumu yalnızca ödeme kuruluşu (iyzico, PayTR, Stripe)
     * sunucu doğrulamalı callback/webhook akışları veya cüzdan tahsilatı tarafından
     * güncellenir.
     */
    public function orderPaymentStatusUpdate(Request $request): JsonResponse
    {
        $customer = Auth::guard('api_customer')->user();
        if (! $customer) {
            return response()->json([
                'success' => false,
                'error' => 'Unauthorized',
            ], 401);
        }

        Log::warning('Blocked direct customer orderPaymentStatusUpdate attempt', [
            'customer_id' => $customer->id,
            'order_id' => $request->input('order_id'),
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'success' => false,
            'message' => 'Sipariş ödeme durumu doğrudan güncellenemez; ödeme sağlayıcı doğrulaması gereklidir.',
        ], 403);
    }
}
