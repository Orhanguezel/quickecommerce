<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Controller;
use App\Models\CargoShipment;
use App\Models\Order;
use App\Models\OrderMaster;
use App\Models\ReturnShipment;
use Illuminate\Http\JsonResponse;

class CustomerCargoController extends Controller
{
    /**
     * Müşterinin siparişinin kargo takip bilgisini getir.
     * GET /customer/orders/{orderId}/cargo
     */
    public function show(int $orderId): JsonResponse
    {
        // Müşterinin kendi siparişi mi kontrol et
        $customerId = auth('api_customer')->id();
        if (! $customerId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $orderMaster = OrderMaster::where('customer_id', $customerId)->pluck('id');
        $order = Order::where('id', $orderId)
            ->whereIn('order_master_id', $orderMaster)
            ->first();

        if (! $order) {
            return response()->json(['success' => false, 'message' => 'Sipariş bulunamadı.'], 404);
        }

        $cargo = CargoShipment::where('order_id', $order->id)
            ->whereNotIn('status', ['cancelled'])
            ->latest()
            ->first();

        if (! $cargo) {
            return response()->json([
                'success' => true,
                'data'    => null,
                'message' => 'Kargo henüz oluşturulmadı.',
            ]);
        }

        $trackingUrl = data_get($cargo->raw_response, 'latest_webhook.tracking_url');
        $trackingUrl = is_string($trackingUrl) && filter_var($trackingUrl, FILTER_VALIDATE_URL)
            && parse_url($trackingUrl, PHP_URL_SCHEME) === 'https' ? $trackingUrl : null;

        return response()->json([
            'success' => true,
            'data'    => [
                'carrier_name'    => $cargo->carrier_name,
                'tracking_url'    => $trackingUrl,
                'tracking_number' => $cargo->tracking_number,
                'barcode'         => $cargo->barcode,
                'status'          => $cargo->status,
                'label_url'       => null, // Müşteriye label gösterme
                'created_at'      => $cargo->created_at,
            ],
        ]);
    }

    /**
     * Müşterinin iade kargo bilgisini getir.
     * GET /customer/orders/{orderId}/return-cargo
     */
    public function getReturnCargo(int $orderId): JsonResponse
    {
        $customerId = auth('api_customer')->id();
        if (! $customerId) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $orderMaster = OrderMaster::where('customer_id', $customerId)->pluck('id');
        $order = Order::where('id', $orderId)
            ->whereIn('order_master_id', $orderMaster)
            ->first();

        if (! $order) {
            return response()->json(['success' => false, 'message' => 'Sipariş bulunamadı.'], 404);
        }

        $returnShipment = ReturnShipment::where('order_id', $order->id)
            ->whereNotIn('status', ['cancelled'])
            ->latest()
            ->first();

        if (! $returnShipment) {
            return response()->json([
                'success' => true,
                'data'    => null,
                'message' => 'İade kargo henüz oluşturulmadı.',
            ]);
        }

        return response()->json([
            'success' => true,
            'data'    => [
                'carrier_name'    => $returnShipment->carrier_name,
                'tracking_number' => $returnShipment->tracking_number,
                'barcode'         => $returnShipment->barcode,
                'label_url'       => $returnShipment->label_url,
                'status'          => $returnShipment->status,
                'created_at'      => $returnShipment->created_at,
            ],
        ]);
    }
}
