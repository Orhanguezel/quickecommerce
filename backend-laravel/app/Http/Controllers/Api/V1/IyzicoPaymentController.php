<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\IyzicoConnectionException;
use App\Models\OrderMaster;
use App\Services\CheckoutStockVerifier;
use App\Services\IyzicoService;
use App\Services\Payment\InstallmentEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use App\Models\FunnelEvent;
use Modules\PaymentGateways\app\Models\PaymentGateway;

class IyzicoPaymentController extends Controller
{
    public function __construct(
        private readonly IyzicoService $iyzicoService,
        private readonly CheckoutStockVerifier $stockVerifier,
        private readonly InstallmentEligibilityService $installmentEligibility,
    ) {
    }

    public function createCheckoutSession(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'order_master_id' => 'required|integer|exists:order_masters,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $customer = auth()->guard('api_customer')->user();
        $orderMaster = OrderMaster::with(['orders.orderDetail.product', 'shippingAddress.area'])->find((int)$request->order_master_id);

        if (!$orderMaster) {
            return response()->json(['success' => false, 'message' => __('messages.data_not_found')], 404);
        }

        if ($orderMaster->customer_id !== $customer->id) {
            return response()->json(['success' => false, 'message' => __('messages.access_denied')], 403);
        }

        if ($orderMaster->payment_status === 'paid') {
            return response()->json(['success' => false, 'message' => __('messages.order_already_paid')], 400);
        }

        // Checkout-oncesi canli stok HARD GUARD: para cekilmeden once, siparis
        // satirlarini tedarikci kaynaginda kontrol et. Tukenmis veya stok sinyali
        // dogrulanamayan urun varsa odeme URL'i URETME.
        $stockLines = [];
        foreach ($orderMaster->orders as $order) {
            foreach ($order->orderDetail as $detail) {
                $stockLines[] = [
                    'product_id' => (int) $detail->product_id,
                    'variant_id' => null,
                    'name' => optional($detail->product)->name,
                ];
            }
        }
        if (!empty($stockLines)) {
            try {
                $stockResult = $this->stockVerifier->verify($stockLines);
                if (!($stockResult['ok'] ?? true)) {
                    $this->trackCheckoutFailure($orderMaster, 'stock_out', $request);
                    return response()->json([
                        'success' => false,
                        'code' => 'stock_out',
                        'message' => __('messages.checkout_stock_out'),
                        'out_of_stock' => $stockResult['out_of_stock'],
                    ], 409);
                }
            } catch (\Throwable $e) {
                Log::error('Checkout stock guard failed-closed', ['order_master_id' => $orderMaster->id, 'error' => $e->getMessage()]);
                $this->trackCheckoutFailure($orderMaster, 'stock_verification_unavailable', $request);
                return response()->json([
                    'success' => false,
                    'code' => 'stock_verification_unavailable',
                    'message' => 'Stok şu anda doğrulanamıyor. Lütfen kısa süre sonra tekrar deneyin.',
                ], 503);
            }
        }

        $gateway = PaymentGateway::where('slug', 'iyzico')->first();
        $rawCredentials = json_decode($gateway?->auth_credentials ?? '{}', true);
        $rawCredentials = is_array($rawCredentials) ? $rawCredentials : [];

        $hasApiKey = $this->hasAnyCredential($rawCredentials, ['api_key', 'iyzico_api_key', 'apiKey']);
        $hasSecretKey = $this->hasAnyCredential($rawCredentials, ['secret_key', 'iyzico_secret_key', 'secretKey', 'api_secret']);
        $marketplaceMode = $this->isMarketplaceEnabled($rawCredentials);
        $hasSubMerchantKey = $this->hasSubMerchantConfiguration($rawCredentials);

        if (!$hasApiKey || !$hasSecretKey) {
            return response()->json([
                'success' => false,
                'message' => __('messages.iyzico_configuration_missing'),
            ], 422);
        }

        if ($marketplaceMode && !$hasSubMerchantKey) {
            return response()->json([
                'success' => false,
                'message' => __('messages.iyzico_sub_merchant_key_missing'),
            ], 422);
        }

        try {
            $config = $this->iyzicoService->getCredentials();
            $credentials = $config['credentials'];

            $callbackUrl = $credentials['iyzico_callback_url']
                ?? (rtrim(config('app.url'), '/') . '/api/v1/iyzico/callback');

            $callbackUrl = $callbackUrl
                . (str_contains($callbackUrl, '?') ? '&' : '?')
                . 'order_master_id=' . $orderMaster->id;

            $fullName = trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''));
            $shippingAddress = $orderMaster->shippingAddress;
            $addressText = (string)($shippingAddress?->address ?? 'Adres belirtilmedi');
            $city = (string)($shippingAddress?->area?->name ?? 'Istanbul');
            $country = 'Turkey';
            $zipCode = (string)($shippingAddress?->postal_code ?? '34000');
            $gsm = (string)($customer->phone ?? $shippingAddress?->contact_number ?? '+905000000000');

            $conversationId = 'order_' . $orderMaster->id . '_' . now()->timestamp;
            $amount = number_format((float)$orderMaster->order_amount, 2, '.', '');
            $currency = strtoupper((string)($orderMaster->currency_code ?? 'TRY'));
            if (!in_array($currency, ['TRY', 'EUR', 'USD', 'GBP', 'IRR', 'NOK', 'RUB', 'CHF'], true)) {
                $currency = 'TRY';
            }

            $marketplaceMode = $this->isMarketplaceEnabled($credentials);
            $basketItems = $this->buildBasketItems($orderMaster, $credentials, $marketplaceMode);
            $installmentEligibility = $this->installmentEligibility->resolveForOrderMaster($orderMaster);
            $enabledInstallments = $installmentEligibility['enabled_installments'] ?? [1];

            $session = $this->iyzicoService->createCheckoutForm([
                'locale' => app()->getLocale() === 'tr' ? 'tr' : 'en',
                'conversation_id' => $conversationId,
                'price' => $amount,
                'paid_price' => $amount,
                'currency' => $currency,
                'basket_id' => (string)$orderMaster->id,
                'callback_url' => $callbackUrl,
                'enabled_installments' => $enabledInstallments,
                'buyer' => [
                    'id' => (string)$customer->id,
                    'name' => (string)($customer->first_name ?: 'Musteri'),
                    'surname' => (string)($customer->last_name ?: 'User'),
                    'gsm_number' => $gsm,
                    'email' => (string)($customer->email ?? 'customer@example.com'),
                    'identity_number' => '11111111111',
                    'last_login_date' => now()->format('Y-m-d H:i:s'),
                    'registration_date' => ($customer->created_at ?? now())->format('Y-m-d H:i:s'),
                    'registration_address' => $addressText,
                    'ip' => (string)$request->ip(),
                    'city' => $city,
                    'country' => $country,
                    'zip_code' => $zipCode,
                ],
                'shipping_address' => [
                    'contact_name' => $fullName !== '' ? $fullName : 'Musteri',
                    'city' => $city,
                    'country' => $country,
                    'address' => $addressText,
                    'zip_code' => $zipCode,
                ],
                'billing_address' => [
                    'contact_name' => $fullName !== '' ? $fullName : 'Musteri',
                    'city' => $city,
                    'country' => $country,
                    'address' => $addressText,
                    'zip_code' => $zipCode,
                ],
                'basket_items' => $basketItems,
            ]);

            if ($session->getStatus() !== 'success' || !$session->getPaymentPageUrl()) {
                Log::error('Iyzico checkout init failed', [
                    'order_master_id' => $orderMaster->id,
                    'customer_id' => $customer->id,
                    'status' => $session->getStatus(),
                    'error_code' => $session->getErrorCode(),
                    'error_message' => $session->getErrorMessage(),
                    'store_ids' => $orderMaster->orders->pluck('store_id')->values()->all(),
                    'is_test_mode' => (bool)($gateway?->is_test_mode),
                    'marketplace_mode' => $marketplaceMode,
                    'has_api_key' => $hasApiKey,
                    'has_secret_key' => $hasSecretKey,
                    'has_sub_merchant_key' => $hasSubMerchantKey,
                ]);
                $this->trackCheckoutFailure($orderMaster, 'iyzico_session_rejected', $request, [
                    'provider_error_code' => $session->getErrorCode(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => __('messages.iyzico_session_create_failed'),
                    'error' => $session->getErrorMessage(),
                ], 422);
            }

            $orderMaster->payment_gateway = 'iyzico';
            $orderMaster->payment_status = 'pending';
            $orderMaster->transaction_ref = $session->getToken();
            $orderMaster->enabled_installments_json = $enabledInstallments;
            $orderMaster->save();

            return response()->json([
                'success' => true,
                'message' => __('messages.iyzico_session_created'),
                'data' => [
                    'checkout_url' => $session->getPaymentPageUrl(),
                    'token' => $session->getToken(),
                    'order_master_id' => $orderMaster->id,
                    'installment_eligibility' => $installmentEligibility,
                ],
            ]);
        } catch (IyzicoConnectionException $e) {
            Log::error('Iyzico checkout connection unavailable', [
                'order_master_id' => $orderMaster->id,
                'customer_id' => $customer->id,
            ]);
            $this->trackCheckoutFailure($orderMaster, 'iyzico_connection_unavailable', $request);

            return response()->json([
                'success' => false,
                'code' => 'iyzico_connection_unavailable',
                'message' => $e->getMessage(),
            ], 503);
        } catch (\RuntimeException $e) {
            Log::warning('Iyzico checkout session validation failed', [
                'order_master_id' => $orderMaster->id ?? null,
                'customer_id' => $customer->id ?? null,
                'is_test_mode' => (bool)($gateway?->is_test_mode),
                'marketplace_mode' => $marketplaceMode,
                'has_api_key' => $hasApiKey,
                'has_secret_key' => $hasSecretKey,
                'has_sub_merchant_key' => $hasSubMerchantKey,
                'message' => $e->getMessage(),
            ]);
            $this->trackCheckoutFailure($orderMaster, 'checkout_validation_failed', $request);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error('Iyzico checkout session exception', [
                'order_master_id' => $orderMaster->id ?? null,
                'customer_id' => $customer->id ?? null,
                'is_test_mode' => (bool)($gateway?->is_test_mode),
                'marketplace_mode' => $marketplaceMode,
                'has_api_key' => $hasApiKey,
                'has_secret_key' => $hasSecretKey,
                'has_sub_merchant_key' => $hasSubMerchantKey,
                'message' => $e->getMessage(),
            ]);
            $this->trackCheckoutFailure($orderMaster, 'checkout_exception', $request);

            return response()->json([
                'success' => false,
                'message' => __('messages.iyzico_session_create_failed'),
            ], 500);
        }
    }

    private function trackCheckoutFailure(OrderMaster $orderMaster, string $code, Request $request, array $meta = []): void
    {
        try {
            FunnelEvent::create([
                'event' => 'payment_failed',
                'subject' => $orderMaster->visitor_id ?: $orderMaster->session_id ?: 'order:' . $orderMaster->id,
                'visitor_id' => $orderMaster->visitor_id,
                'session_id' => $orderMaster->session_id,
                'customer_id' => $orderMaster->customer_id,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'referer' => $request->headers->get('referer'),
                'order_id' => $orderMaster->id,
                'amount' => $orderMaster->order_amount,
                'meta' => ['failure_code' => $code] + $meta,
                'occurred_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Checkout failure analytics could not be recorded', ['order_id' => $orderMaster->id, 'code' => $code]);
        }
    }

    public function createCheckoutSessionForWallet(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'wallet_id'         => 'required|integer',
            'wallet_history_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        // Support customer, seller/admin, and store wallet owners
        $customer = auth()->guard('api_customer')->user();
        $user = auth()->user();

        $walletHistory = \Modules\Wallet\app\Models\WalletTransaction::with('wallet')
            ->find((int) $request->wallet_history_id);

        if (! $walletHistory) {
            return response()->json(['success' => false, 'message' => __('messages.data_not_found')], 404);
        }

        $wallet = $walletHistory->wallet;
        $ownerMatch = false;
        if ($wallet) {
            if ($customer && $wallet->owner_type === 'App\\Models\\Customer' && (int) $wallet->owner_id === (int) $customer->id) {
                $ownerMatch = true;
            } elseif ($user && $wallet->owner_type === 'App\\Models\\User' && (int) $wallet->owner_id === (int) $user->id) {
                $ownerMatch = true;
                $customer = $customer ?? $user;
            } elseif ($user && $wallet->owner_type === 'App\\Models\\Store') {
                // Store wallet: check if authenticated user is the store seller
                $store = \App\Models\Store::find($wallet->owner_id);
                if ($store && (int) $store->store_seller_id === (int) $user->id) {
                    $ownerMatch = true;
                    $customer = $customer ?? $user;
                }
            }
        }
        if (! $wallet || ! $ownerMatch) {
            return response()->json(['success' => false, 'message' => __('messages.access_denied')], 403);
        }

        if ($walletHistory->payment_status === 'paid') {
            return response()->json(['success' => false, 'message' => __('messages.order_already_paid')], 400);
        }

        $gateway         = PaymentGateway::where('slug', 'iyzico')->first();
        $rawCredentials  = json_decode($gateway?->auth_credentials ?? '{}', true);
        $rawCredentials  = is_array($rawCredentials) ? $rawCredentials : [];

        $hasApiKey    = $this->hasAnyCredential($rawCredentials, ['api_key', 'iyzico_api_key', 'apiKey']);
        $hasSecretKey = $this->hasAnyCredential($rawCredentials, ['secret_key', 'iyzico_secret_key', 'secretKey', 'api_secret']);

        if (! $hasApiKey || ! $hasSecretKey) {
            return response()->json(['success' => false, 'message' => __('messages.iyzico_configuration_missing')], 422);
        }

        try {
            $config      = $this->iyzicoService->getCredentials();
            $credentials = $config['credentials'];

            $callbackUrl = rtrim(config('app.url'), '/') . '/api/v1/iyzico/wallet-callback'
                . '?wallet_history_id=' . $walletHistory->id;

            $fullName    = trim(($customer->first_name ?? '') . ' ' . ($customer->last_name ?? ''));
            $addressText = 'Adres belirtilmedi';
            $city        = 'Istanbul';
            $country     = 'Turkey';
            $zipCode     = '34000';
            $gsm         = (string) ($customer->phone ?? '+905000000000');

            $conversationId = 'wallet_' . $walletHistory->id . '_' . now()->timestamp;

            // Reconstruct the original user-facing amount (stored amount is in system currency)
            $exchangeRate       = max((float) ($walletHistory->exchange_rate ?? 1), 0.000001);
            $originalUserAmount = round((float) $walletHistory->amount * $exchangeRate, 2);
            if ($originalUserAmount <= 0) {
                $originalUserAmount = (float) $walletHistory->amount;
            }
            $amount   = number_format($originalUserAmount, 2, '.', '');
            $currency = strtoupper((string) ($walletHistory->currency_code ?? 'TRY'));
            if (! in_array($currency, ['TRY', 'EUR', 'USD', 'GBP', 'IRR', 'NOK', 'RUB', 'CHF'], true)) {
                $currency = 'TRY';
            }

            // Wallet deposit is not a marketplace transaction — use LISTING payment group
            // This avoids the subMerchantKey requirement for non-product payments
            $basketItem = [
                'id'         => 'WALLET-' . $walletHistory->id,
                'name'       => 'Wallet Recharge #' . $walletHistory->id,
                'category_1' => 'Wallet',
                'category_2' => 'Deposit',
                'item_type'  => 'VIRTUAL',
                'price'      => $amount,
            ];

            $session = $this->iyzicoService->createCheckoutForm([
                'locale'          => app()->getLocale() === 'tr' ? 'tr' : 'en',
                'conversation_id' => $conversationId,
                'price'           => $amount,
                'paid_price'      => $amount,
                'currency'        => $currency,
                'basket_id'       => 'wallet_' . $walletHistory->id,
                'payment_group'   => \Iyzipay\Model\PaymentGroup::LISTING,
                'callback_url'    => $callbackUrl,
                'buyer'           => [
                    'id'                  => (string) $customer->id,
                    'name'                => (string) ($customer->first_name ?: 'Musteri'),
                    'surname'             => (string) ($customer->last_name ?: 'User'),
                    'gsm_number'          => $gsm,
                    'email'               => (string) ($customer->email ?? 'customer@example.com'),
                    'identity_number'     => '11111111111',
                    'last_login_date'     => now()->format('Y-m-d H:i:s'),
                    'registration_date'   => ($customer->created_at ?? now())->format('Y-m-d H:i:s'),
                    'registration_address'=> $addressText,
                    'ip'                  => (string) $request->ip(),
                    'city'                => $city,
                    'country'             => $country,
                    'zip_code'            => $zipCode,
                ],
                'shipping_address' => [
                    'contact_name' => $fullName !== '' ? $fullName : 'Musteri',
                    'city'         => $city,
                    'country'      => $country,
                    'address'      => $addressText,
                    'zip_code'     => $zipCode,
                ],
                'billing_address' => [
                    'contact_name' => $fullName !== '' ? $fullName : 'Musteri',
                    'city'         => $city,
                    'country'      => $country,
                    'address'      => $addressText,
                    'zip_code'     => $zipCode,
                ],
                'basket_items' => [$basketItem],
            ]);

            if ($session->getStatus() !== 'success' || ! $session->getPaymentPageUrl()) {
                Log::error('Iyzico wallet checkout init failed', [
                    'wallet_history_id' => $walletHistory->id,
                    'customer_id'       => $customer->id,
                    'status'            => $session->getStatus(),
                    'error_code'        => $session->getErrorCode(),
                    'error_message'     => $session->getErrorMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => __('messages.iyzico_session_create_failed'),
                    'error'   => $session->getErrorMessage(),
                ], 422);
            }

            $walletHistory->payment_gateway = 'iyzico';
            $walletHistory->transaction_ref = $session->getToken();
            $walletHistory->save();

            return response()->json([
                'success' => true,
                'data'    => [
                    'checkout_url'      => $session->getPaymentPageUrl(),
                    'token'             => $session->getToken(),
                    'wallet_history_id' => $walletHistory->id,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Iyzico wallet session exception', [
                'wallet_history_id' => $walletHistory->id ?? null,
                'customer_id'       => $customer->id ?? null,
                'message'           => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => __('messages.iyzico_session_create_failed')], 500);
        }
    }

    public function walletCallback(Request $request)
    {
        $walletHistoryId = (int) $request->get('wallet_history_id');
        $token           = (string) $request->get('token', '');
        $conversationId  = (string) $request->get('conversationId', 'wallet_' . $walletHistoryId);

        $frontendUrl = rtrim(config('app.frontend_url'), '/');
        $adminUrl    = rtrim(config('app.admin_url', $frontendUrl), '/');

        // Determine redirect based on wallet owner type
        $walletHistoryForRedirect = \Modules\Wallet\app\Models\WalletTransaction::with('wallet')->find($walletHistoryId);
        $walletOwnerType = $walletHistoryForRedirect?->wallet?->owner_type;
        $isSellerWallet = in_array($walletOwnerType, ['App\\Models\\User', 'App\\Models\\Store']);
        if ($isSellerWallet) {
            $successUrl = $adminUrl . '/tr/seller/store/financial/wallet?wallet_success=1';
            $cancelUrl  = $adminUrl . '/tr/seller/store/financial/wallet?payment=failed';
        } else {
            $successUrl = $frontendUrl . '/tr/hesabim?tab=wallet&wallet_success=1';
            $cancelUrl  = $frontendUrl . '/tr/hesabim?tab=wallet&payment=failed';
        }

        if ($token === '' || $walletHistoryId <= 0) {
            Log::warning('Iyzico wallet callback missing token/id', [
                'wallet_history_id' => $walletHistoryId,
                'has_token'         => $token !== '',
            ]);

            return redirect()->to($cancelUrl);
        }

        $walletHistory = $walletHistoryForRedirect;
        if (! $walletHistory) {
            return redirect()->to($cancelUrl);
        }

        try {
            $result = $this->iyzicoService->retrieveCheckoutForm($token, $conversationId);

            Log::info('Iyzico wallet callback result', [
                'wallet_history_id' => $walletHistory->id,
                'status'            => $result->getStatus(),
                'payment_status'    => $result->getPaymentStatus(),
                'payment_id'        => $result->getPaymentId(),
                'error_code'        => $result->getErrorCode(),
                'error_message'     => $result->getErrorMessage(),
                'price'             => $result->getPrice(),
                'paid_price'        => $result->getPaidPrice(),
                'raw_result'        => method_exists($result, 'getRawResult') ? $result->getRawResult() : 'N/A',
            ]);

            if ($result->getStatus() === 'success' && strtoupper((string) $result->getPaymentStatus()) === 'SUCCESS') {
                $walletHistory->payment_status = 'paid';
                $walletHistory->status         = 1;
                $walletHistory->transaction_ref = (string) ($result->getPaymentId() ?: $token);
                $walletHistory->save();

                $wallet = $walletHistory->wallet;
                if ($wallet) {
                    $wallet->balance  = (float) $wallet->balance + (float) $walletHistory->amount;
                    $wallet->earnings = (float) $wallet->earnings + (float) $walletHistory->amount;
                    $wallet->save();
                }

                Log::info('Iyzico wallet payment verified', [
                    'wallet_history_id' => $walletHistory->id,
                    'payment_id'        => $result->getPaymentId(),
                ]);

                return redirect()->to($successUrl);
            }

            $walletHistory->payment_status = 'failed';
            $walletHistory->save();

            Log::warning('Iyzico wallet payment not completed', [
                'wallet_history_id' => $walletHistory->id,
                'status'            => $result->getStatus(),
                'payment_status'    => $result->getPaymentStatus(),
                'error_code'        => $result->getErrorCode(),
                'error_message'     => $result->getErrorMessage(),
            ]);

            return redirect()->to($cancelUrl);
        } catch (\Throwable $e) {
            Log::error('Iyzico wallet callback exception', [
                'wallet_history_id' => $walletHistoryId,
                'message'           => $e->getMessage(),
            ]);

            return redirect()->to($cancelUrl);
        }
    }

    public function callback(Request $request)
    {
        $orderMasterId = (int)$request->get('order_master_id');
        $token = (string)$request->get('token', '');
        $conversationId = (string)$request->get('conversationId', 'order_' . $orderMasterId);

        $successTemplate = rtrim(config('app.frontend_url'), '/') . '/siparis-basarili?order={ORDER_MASTER_ID}';
        $cancelTemplate = rtrim(config('app.frontend_url'), '/') . '/odeme?payment=failed&order={ORDER_MASTER_ID}';
        try {
            $credentials = $this->iyzicoService->getCredentials()['credentials'];
            $successTemplate = (string)($credentials['iyzico_success_url'] ?? $successTemplate);
            $cancelTemplate = (string)($credentials['iyzico_cancel_url'] ?? $cancelTemplate);
        } catch (\Throwable $e) {
            Log::warning('Iyzico callback template fallback used', ['message' => $e->getMessage()]);
        }
        $successUrl = str_replace('{ORDER_MASTER_ID}', (string)$orderMasterId, $successTemplate);
        $cancelUrl = str_replace('{ORDER_MASTER_ID}', (string)$orderMasterId, $cancelTemplate);

        if ($token === '' || $orderMasterId <= 0) {
            Log::warning('Iyzico callback missing token/order id', [
                'order_master_id' => $orderMasterId,
                'has_token' => $token !== '',
            ]);

            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => __('messages.iyzico_payment_not_completed')], 422)
                : redirect()->to($cancelUrl);
        }

        $orderMaster = OrderMaster::with('orders')->find($orderMasterId);
        if (!$orderMaster) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => __('messages.data_not_found')], 404)
                : redirect()->to($cancelUrl);
        }

        try {
            $result = $this->iyzicoService->retrieveCheckoutForm($token, $conversationId);

            if ($result->getStatus() === 'success' && strtoupper((string)$result->getPaymentStatus()) === 'SUCCESS') {
                $orderMaster->payment_gateway = 'iyzico';
                $orderMaster->payment_status = 'paid';
                $orderMaster->transaction_ref = (string)($result->getPaymentId() ?: $token);
                $paidAmount = (float)($result->getPaidPrice() ?: $orderMaster->order_amount);
                $orderMaster->paid_amount = $paidAmount;
                $orderMaster->iyzico_payment_id = (string)$result->getPaymentId();
                $installmentCount = max(1, (int)(method_exists($result, 'getInstallment') ? $result->getInstallment() : 1));
                $orderMaster->installment_count = $installmentCount;
                $orderMaster->installment_fee_amount = max(0.0, round($paidAmount - (float)$orderMaster->order_amount, 2));
                $orderMaster->card_family = method_exists($result, 'getCardFamily') ? ($result->getCardFamily() ?: null) : null;
                $orderMaster->card_association = method_exists($result, 'getCardAssociation') ? ($result->getCardAssociation() ?: null) : null;
                $rawBin = method_exists($result, 'getBinNumber') ? (string) ($result->getBinNumber() ?: '') : '';
                $cleanBin = substr(preg_replace('/\D/', '', $rawBin) ?? '', 0, 6);
                $orderMaster->bin_number = $cleanBin !== '' ? $cleanBin : null;

                // 2026-06-05: iyzico "Onay bazli tahsilat" mode'unda merchant
                // her paymentTransactionId icin Approval gondermek zorunda.
                // Bu icin callback'te paymentItems'i sakla — admin sonradan
                // tek tuk approve eder, tum item'lar gecer.
                $transactionIds = [];
                foreach ((array) $result->getPaymentItems() as $item) {
                    $tid = method_exists($item, 'getPaymentTransactionId') ? $item->getPaymentTransactionId() : null;
                    if ($tid) {
                        $transactionIds[] = (string) $tid;
                    }
                }
                if (!empty($transactionIds)) {
                    $orderMaster->iyzico_payment_items_json = json_encode($transactionIds);
                }

                \Illuminate\Support\Facades\DB::transaction(function () use ($orderMaster) {
                    $orderMaster->save();
                    $orderMaster->orders()->update(['payment_status' => 'paid']);
                    app(\App\Services\Whatsapp\WhatsappEventService::class)->payment($orderMaster);
                });

                // 2026-06-05: Post-order stok teyit jobu — 30 dk sonra canli
                // scraper ile dogrula. Bool-only kaynaklar (provitanya, proteinmax)
                // gun icinde stok bitirebilir; bu noktada otomatik iptal+iade.
                \App\Jobs\PostOrderStockCheckJob::dispatch($orderMaster->id)
                    ->delay(now()->addMinutes(30));

                Log::info('Iyzico payment verified', [
                    'order_master_id' => $orderMaster->id,
                    'payment_id' => $result->getPaymentId(),
                    'token' => $token,
                    'installment_count' => $orderMaster->installment_count,
                    'installment_fee_amount' => $orderMaster->installment_fee_amount,
                    'card_family' => $orderMaster->card_family,
                    'transaction_ids' => count($transactionIds),
                    'post_order_check_at' => now()->addMinutes(30)->toIso8601String(),
                ]);

                return $request->expectsJson()
                    ? response()->json(['success' => true, 'message' => __('messages.iyzico_payment_verified')])
                    : redirect()->to($successUrl);
            }

            $orderMaster->payment_status = 'failed';
            $orderMaster->save();

            $iyzicoError = trim((string) $result->getErrorMessage());

            Log::warning('Iyzico payment not completed', [
                'order_master_id' => $orderMaster->id,
                'status' => $result->getStatus(),
                'payment_status' => $result->getPaymentStatus(),
                'error_code' => $result->getErrorCode(),
                'error_message' => $iyzicoError,
            ]);

            // iyzico'nun Turkce hata mesajini musteriye ilet (orn. "Kart sahibinin
            // bu islemi yapmaya izni yok", "Yetersiz bakiye") — generic "odeme
            // alinamadi" yerine net sebep, musteri farkli kart deneyebilsin.
            $cancelWithReason = $iyzicoError !== ''
                ? $cancelUrl . (str_contains($cancelUrl, '?') ? '&' : '?') . 'reason=' . rawurlencode($iyzicoError)
                : $cancelUrl;

            return $request->expectsJson()
                ? response()->json([
                    'success' => false,
                    'message' => __('messages.iyzico_payment_not_completed'),
                    'reason' => $iyzicoError ?: null,
                    'error_code' => (string) $result->getErrorCode(),
                ], 422)
                : redirect()->to($cancelWithReason);
        } catch (IyzicoConnectionException $e) {
            // An empty/unparseable transport response says nothing about the
            // card result. Keep the order pending so a later reconciliation
            // can verify it; never turn uncertainty into a failed payment.
            Log::warning('Iyzico callback verification deferred', [
                'order_master_id' => $orderMasterId,
                'message' => $e->getMessage(),
            ]);

            $pendingUrl = $successUrl
                . (str_contains($successUrl, '?') ? '&' : '?')
                . 'verification=pending';

            return $request->expectsJson()
                ? response()->json([
                    'success' => false,
                    'code' => 'payment_verification_pending',
                    'message' => 'Ödemeniz alındı; banka sonucu doğrulanıyor. Sipariş durumunuz kısa süre içinde güncellenecek.',
                ], 202)
                : redirect()->to($pendingUrl);
        } catch (\Throwable $e) {
            Log::error('Iyzico callback exception', [
                'order_master_id' => $orderMasterId,
                'message' => $e->getMessage(),
            ]);

            return $request->expectsJson()
                ? response()->json([
                    'success' => false,
                    'message' => __('messages.iyzico_payment_not_completed'),
                ], 500)
                : redirect()->to($cancelUrl);
        }
    }

    private function buildBasketItems(OrderMaster $orderMaster, array $credentials, bool $marketplaceMode): array
    {
        $basketItems = [];

        foreach ($orderMaster->orders as $order) {
            $storeId = (int)($order->store_id ?? 0);
            $subMerchantKey = $marketplaceMode
                ? $this->resolveStoreSubMerchantKey($storeId, $credentials)
                : null;
            $details = $order->orderDetail;
            $detailsTotal = 0.0;

            if (!empty($details) && $details->count() > 0) {
                foreach ($details as $detail) {
                    $linePrice = (float)($detail->line_total_price ?? 0);
                    if ($linePrice <= 0) {
                        $linePrice = (float)(($detail->price ?? 0) * ($detail->quantity ?? 1));
                    }
                    $linePrice = round(max(0, $linePrice), 2);
                    if ($linePrice <= 0) {
                        continue;
                    }

                    $detailsTotal += $linePrice;
                    $basketItems[] = [
                        'id' => 'ORD' . $order->id . '-DET' . $detail->id,
                        'name' => (string)($detail->product?->name ?? ('Product #' . ($detail->product_id ?? $detail->id))),
                        'category_1' => 'Ecommerce',
                        'category_2' => 'OrderItem',
                        'item_type' => 'PHYSICAL',
                        'price' => number_format($linePrice, 2, '.', ''),
                    ];
                    if ($marketplaceMode) {
                        $basketItems[array_key_last($basketItems)]['sub_merchant_key'] = $subMerchantKey;
                        $basketItems[array_key_last($basketItems)]['sub_merchant_price'] = number_format($linePrice, 2, '.', '');
                    }
                }
            }

            $orderAmount = round((float)($order->order_amount ?? 0), 2);
            if ($orderAmount <= 0) {
                continue;
            }

            if ($detailsTotal <= 0) {
                $basketItems[] = [
                    'id' => 'ORD' . $order->id,
                    'name' => 'Order #' . $order->id,
                    'category_1' => 'Ecommerce',
                    'category_2' => 'Order',
                    'item_type' => 'PHYSICAL',
                    'price' => number_format($orderAmount, 2, '.', ''),
                ];
                if ($marketplaceMode) {
                    $basketItems[array_key_last($basketItems)]['sub_merchant_key'] = $subMerchantKey;
                    $basketItems[array_key_last($basketItems)]['sub_merchant_price'] = number_format($orderAmount, 2, '.', '');
                }
                continue;
            }

            $remainder = round($orderAmount - $detailsTotal, 2);
            if ($remainder > 0) {
                $basketItems[] = [
                    'id' => 'ORD' . $order->id . '-ADJ',
                    'name' => 'Order #' . $order->id . ' Service',
                    'category_1' => 'Ecommerce',
                    'category_2' => 'Service',
                    'item_type' => 'VIRTUAL',
                    'price' => number_format($remainder, 2, '.', ''),
                ];
                if ($marketplaceMode) {
                    $basketItems[array_key_last($basketItems)]['sub_merchant_key'] = $subMerchantKey;
                    $basketItems[array_key_last($basketItems)]['sub_merchant_price'] = number_format($remainder, 2, '.', '');
                }
            }
        }

        return $basketItems;
    }

    public function isMarketplaceEnabled(array $credentials): bool
    {
        $raw = $credentials['marketplace_mode']
            ?? $credentials['iyzico_marketplace_mode']
            ?? null;

        return $this->toBooleanStrict($raw);
    }

    public function hasSubMerchantConfiguration(array $credentials): bool
    {
        if (trim((string)($credentials['sub_merchant_key'] ?? '')) !== '') {
            return true;
        }
        if (trim((string)($credentials['default_sub_merchant_key'] ?? '')) !== '') {
            return true;
        }
        if (trim((string)($credentials['marketplace_sub_merchant_key'] ?? '')) !== '') {
            return true;
        }

        $maps = [
            $credentials['store_sub_merchant_keys'] ?? null,
            $credentials['sub_merchant_keys'] ?? null,
        ];

        foreach ($maps as $map) {
            if (is_string($map)) {
                $trimmed = trim($map);
                if ($trimmed === '' || $trimmed === '{}' || $trimmed === '[]' || strtolower($trimmed) === 'null') {
                    continue;
                }
                $decoded = json_decode($trimmed, true);
                $map = is_array($decoded) ? $decoded : [];
            }

            if (is_array($map)) {
                foreach ($map as $value) {
                    if (trim((string)$value) !== '') {
                        return true;
                    }
                }
            }
        }

        foreach ($credentials as $key => $value) {
            if (str_starts_with((string)$key, 'store_') && str_ends_with((string)$key, '_sub_merchant_key')) {
                if (trim((string)$value) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    private function toBooleanStrict(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        $normalized = strtolower(trim((string)$value));
        if ($normalized === '' || $normalized === '{}' || $normalized === '[]' || $normalized === 'null') {
            return false;
        }
        return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
    }

    private function hasAnyCredential(array $credentials, array $keys): bool
    {
        foreach ($keys as $key) {
            if (trim((string)($credentials[$key] ?? '')) !== '') {
                return true;
            }
        }
        return false;
    }

    private function resolveStoreSubMerchantKey(int $storeId, array $credentials): string
    {
        $storeMap = $credentials['store_sub_merchant_keys'] ?? $credentials['sub_merchant_keys'] ?? [];
        if (is_string($storeMap)) {
            $decoded = json_decode($storeMap, true);
            $storeMap = is_array($decoded) ? $decoded : [];
        }

        if (is_array($storeMap)) {
            $byInt = trim((string)($storeMap[$storeId] ?? ''));
            $byString = trim((string)($storeMap[(string)$storeId] ?? ''));
            if ($byInt !== '') {
                return $byInt;
            }
            if ($byString !== '') {
                return $byString;
            }
        }

        $byDirectStoreKey = trim((string)($credentials['store_' . $storeId . '_sub_merchant_key'] ?? ''));
        if ($byDirectStoreKey !== '') {
            return $byDirectStoreKey;
        }

        $globalFallback = trim((string)(
            $credentials['sub_merchant_key']
            ?? $credentials['default_sub_merchant_key']
            ?? $credentials['marketplace_sub_merchant_key']
            ?? ''
        ));

        if ($globalFallback !== '') {
            return $globalFallback;
        }

        throw new \RuntimeException(__('messages.iyzico_sub_merchant_key_missing') . ' store_id=' . $storeId);
    }

    public function createCheckoutSessionForSubscription(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'subscription_history_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'errors' => $validator->errors()], 422);
        }

        $user = auth()->user();
        $subscriptionHistory = \Modules\Subscription\app\Models\SubscriptionHistory::find((int) $request->subscription_history_id);

        if (! $subscriptionHistory) {
            return response()->json(['success' => false, 'message' => __('messages.data_not_found')], 404);
        }

        // Verify store belongs to seller
        $store = \App\Models\Store::where('id', $subscriptionHistory->store_id)
            ->where('store_seller_id', $user->id)
            ->first();

        if (! $store) {
            return response()->json(['success' => false, 'message' => __('messages.access_denied')], 403);
        }

        if ($subscriptionHistory->payment_status === 'paid') {
            return response()->json(['success' => false, 'message' => __('messages.order_already_paid')], 400);
        }

        $gateway = PaymentGateway::where('slug', 'iyzico')->first();
        $rawCredentials = json_decode($gateway?->auth_credentials ?? '{}', true);
        $rawCredentials = is_array($rawCredentials) ? $rawCredentials : [];

        $hasApiKey = $this->hasAnyCredential($rawCredentials, ['api_key', 'iyzico_api_key', 'apiKey']);
        $hasSecretKey = $this->hasAnyCredential($rawCredentials, ['secret_key', 'iyzico_secret_key', 'secretKey', 'api_secret']);

        if (! $hasApiKey || ! $hasSecretKey) {
            return response()->json(['success' => false, 'message' => __('messages.iyzico_configuration_missing')], 422);
        }

        try {
            $config = $this->iyzicoService->getCredentials();
            $credentials = $config['credentials'];

            $callbackUrl = rtrim(config('app.url'), '/') . '/api/v1/iyzico/subscription-callback'
                . '?subscription_history_id=' . $subscriptionHistory->id;

            $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
            $conversationId = 'sub_' . $subscriptionHistory->id . '_' . now()->timestamp;

            $amount = number_format((float) $subscriptionHistory->price, 2, '.', '');
            $currency = 'TRY';

            $basketItem = [
                'id' => 'SUB-' . $subscriptionHistory->id,
                'name' => 'Subscription: ' . ($subscriptionHistory->name ?? 'Package'),
                'category_1' => 'Subscription',
                'category_2' => 'Package',
                'item_type' => 'VIRTUAL',
                'price' => $amount,
            ];

            $session = $this->iyzicoService->createCheckoutForm([
                'locale' => app()->getLocale() === 'tr' ? 'tr' : 'en',
                'conversation_id' => $conversationId,
                'price' => $amount,
                'paid_price' => $amount,
                'currency' => $currency,
                'basket_id' => 'sub_' . $subscriptionHistory->id,
                'payment_group' => \Iyzipay\Model\PaymentGroup::LISTING,
                'callback_url' => $callbackUrl,
                'buyer' => [
                    'id' => (string) $user->id,
                    'name' => (string) ($user->first_name ?: 'Seller'),
                    'surname' => (string) ($user->last_name ?: 'User'),
                    'gsm_number' => (string) ($user->phone ?? '+905000000000'),
                    'email' => (string) ($user->email ?? 'seller@example.com'),
                    'identity_number' => '11111111111',
                    'last_login_date' => now()->format('Y-m-d H:i:s'),
                    'registration_date' => ($user->created_at ?? now())->format('Y-m-d H:i:s'),
                    'registration_address' => 'Adres belirtilmedi',
                    'ip' => (string) $request->ip(),
                    'city' => 'Istanbul',
                    'country' => 'Turkey',
                    'zip_code' => '34000',
                ],
                'shipping_address' => [
                    'contact_name' => $fullName !== '' ? $fullName : 'Seller',
                    'city' => 'Istanbul',
                    'country' => 'Turkey',
                    'address' => 'Adres belirtilmedi',
                    'zip_code' => '34000',
                ],
                'billing_address' => [
                    'contact_name' => $fullName !== '' ? $fullName : 'Seller',
                    'city' => 'Istanbul',
                    'country' => 'Turkey',
                    'address' => 'Adres belirtilmedi',
                    'zip_code' => '34000',
                ],
                'basket_items' => [$basketItem],
            ]);

            if ($session->getStatus() !== 'success' || ! $session->getPaymentPageUrl()) {
                Log::error('Iyzico subscription checkout init failed', [
                    'subscription_history_id' => $subscriptionHistory->id,
                    'status' => $session->getStatus(),
                    'error_code' => $session->getErrorCode(),
                    'error_message' => $session->getErrorMessage(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => __('messages.iyzico_session_create_failed'),
                    'error' => $session->getErrorMessage(),
                ], 422);
            }

            $subscriptionHistory->payment_gateway = 'iyzico';
            $subscriptionHistory->transaction_ref = $session->getToken();
            $subscriptionHistory->save();

            return response()->json([
                'success' => true,
                'data' => [
                    'checkout_url' => $session->getPaymentPageUrl(),
                    'token' => $session->getToken(),
                    'subscription_history_id' => $subscriptionHistory->id,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('Iyzico subscription session exception', [
                'subscription_history_id' => $subscriptionHistory->id ?? null,
                'message' => $e->getMessage(),
            ]);

            return response()->json(['success' => false, 'message' => __('messages.iyzico_session_create_failed')], 500);
        }
    }

    public function subscriptionCallback(Request $request)
    {
        $subscriptionHistoryId = (int) $request->get('subscription_history_id');
        $token = (string) $request->get('token', '');
        $conversationId = (string) $request->get('conversationId', 'sub_' . $subscriptionHistoryId);

        $adminUrl = rtrim(config('app.admin_url', config('app.url')), '/');
        $successUrl = $adminUrl . '/tr/seller/store/settings/business-plan?payment_success=1';
        $cancelUrl = $adminUrl . '/tr/seller/store/settings/business-plan?payment=failed';

        if ($token === '' || $subscriptionHistoryId <= 0) {
            return redirect()->to($cancelUrl);
        }

        $subscriptionHistory = \Modules\Subscription\app\Models\SubscriptionHistory::find($subscriptionHistoryId);
        if (! $subscriptionHistory) {
            return redirect()->to($cancelUrl);
        }

        try {
            $result = $this->iyzicoService->retrieveCheckoutForm($token, $conversationId);

            if ($result->getStatus() === 'success' && strtoupper((string) $result->getPaymentStatus()) === 'SUCCESS') {
                $subscriptionHistory->payment_status = 'paid';
                $subscriptionHistory->status = 1;
                $subscriptionHistory->transaction_ref = (string) ($result->getPaymentId() ?: $token);
                $subscriptionHistory->save();

                // Activate subscription
                $storeSubscription = \Modules\Subscription\app\Models\StoreSubscription::where('store_id', $subscriptionHistory->store_id)->first();
                if ($storeSubscription) {
                    $storeSubscription->update([
                        'subscription_id' => $subscriptionHistory->subscription_id,
                        'name' => $subscriptionHistory->name,
                        'type' => $subscriptionHistory->type,
                        'validity' => $storeSubscription->validity + $subscriptionHistory->validity,
                        'price' => $subscriptionHistory->price,
                        'pos_system' => $subscriptionHistory->pos_system,
                        'self_delivery' => $subscriptionHistory->self_delivery,
                        'mobile_app' => $subscriptionHistory->mobile_app,
                        'live_chat' => $subscriptionHistory->live_chat,
                        'order_limit' => $storeSubscription->order_limit + $subscriptionHistory->order_limit,
                        'product_limit' => $storeSubscription->product_limit + $subscriptionHistory->product_limit,
                        'product_featured_limit' => $storeSubscription->product_featured_limit + $subscriptionHistory->product_featured_limit,
                        'payment_gateway' => 'iyzico',
                        'payment_status' => 'paid',
                        'transaction_ref' => $subscriptionHistory->transaction_ref,
                        'expire_date' => $subscriptionHistory->expire_date,
                        'status' => 1,
                    ]);
                }

                // Update store subscription_type
                \App\Models\Store::where('id', $subscriptionHistory->store_id)
                    ->update(['subscription_type' => 'subscription']);

                Log::info('Iyzico subscription payment verified', [
                    'subscription_history_id' => $subscriptionHistory->id,
                    'payment_id' => $result->getPaymentId(),
                ]);

                return redirect()->to($successUrl);
            }

            $subscriptionHistory->payment_status = 'failed';
            $subscriptionHistory->save();

            return redirect()->to($cancelUrl);
        } catch (\Throwable $e) {
            Log::error('Iyzico subscription callback exception', [
                'subscription_history_id' => $subscriptionHistoryId,
                'message' => $e->getMessage(),
            ]);

            return redirect()->to($cancelUrl);
        }
    }
}
