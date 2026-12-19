<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Customer\CustomerAccountHubController;
use App\Http\Controllers\Api\V1\Customer\CustomerAddressManageController;
use App\Http\Controllers\Api\V1\Customer\CustomerSupportTicketManageController;
use App\Http\Controllers\Api\V1\Customer\OrderPaymentController;
use App\Interfaces\AddressManageInterface;
use App\Interfaces\SupportTicketSystemInterface;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\SellerApplication;
use App\Models\User;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Modules\Wallet\app\Http\Controllers\Api\WalletCommonController;
use Modules\Wallet\app\Models\Wallet;
use Modules\Wallet\app\Models\WalletTransaction;
use Tests\TestCase;

class CustomerAccountCenterSecurityAndHubTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
        ]);
        DB::purge('sqlite');

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->boolean('email_verified')->default(true);
            $table->boolean('personalization_enabled')->default(true);
            $table->boolean('marketing_consent')->default(false);
            $table->timestamp('personalization_updated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->unique();
            $table->string('activity_scope')->default('store_level');
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_seller_id');
            $table->string('name');
            $table->string('slug')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('customer_addresses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->string('title')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('title')->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_masters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->boolean('is_test')->default(false);
            $table->string('payment_status')->default('pending');
            $table->decimal('order_amount', 12, 2)->default(0);
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_master_id');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('status')->default('pending');
            $table->string('payment_status')->default('pending');
            $table->decimal('order_amount', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('order_refunds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('owner_id');
            $table->string('owner_type');
            $table->decimal('balance', 12, 2)->default(0);
            $table->decimal('earnings', 12, 2)->default(0);
            $table->decimal('withdrawn', 12, 2)->default(0);
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('wallet_id');
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('type')->default('credit');
            $table->string('purpose')->default('deposit');
            $table->string('payment_gateway')->nullable();
            $table->string('payment_status')->default('pending');
            $table->string('transaction_ref')->nullable();
            $table->text('transaction_details')->nullable();
            $table->tinyInteger('status')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('wishlists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
        });

        Schema::create('seller_applications', function (Blueprint $table) {
            $table->id();
            $table->string('tracking_code', 32)->nullable();
            $table->unsignedBigInteger('user_id');
            $table->string('company_name')->nullable();
            $table->string('bank_iban')->nullable();
            $table->tinyInteger('status')->default(0);
            $table->text('admin_note')->nullable();
            $table->text('internal_note')->nullable();
            $table->json('missing_docs_list')->nullable();
            $table->timestamps();
        });

        Schema::create('chats', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('user_type')->nullable();
            $table->timestamps();
        });
    }

    public function test_customer_a_cannot_access_or_mutate_customer_b_support_tickets_idor(): void
    {
        $customerA = Customer::create(['first_name' => 'Ali', 'email' => 'ali@example.com']);
        $customerB = Customer::create(['first_name' => 'Veli', 'email' => 'veli@example.com']);

        $ticketB = DB::table('tickets')->insertGetId([
            'customer_id' => $customerB->id,
            'title' => 'Veli Özel Destek Talebi',
            'status' => 1,
        ]);

        $ticketRepo = Mockery::mock(SupportTicketSystemInterface::class);
        $ticketRepo->shouldNotReceive('resolveTicket');
        $ticketRepo->shouldNotReceive('addMessage');
        $ticketRepo->shouldNotReceive('getTicketMessages');

        $controller = new CustomerSupportTicketManageController($ticketRepo);
        $this->actingAs($customerA, 'api_customer');

        // 1. Read messages of Customer B's ticket -> 404
        $msgsResp = $controller->ticketMessages(Request::create('/api/v1/customer/support-ticket/messages/' . $ticketB, 'GET'), $ticketB);
        $this->assertSame(404, $msgsResp->getStatusCode());

        // 2. Post message into Customer B's ticket -> 404
        $addResp = $controller->addTicketMessage(Request::create('/api/v1/customer/support-ticket/add-message', 'POST', [
            'ticket_id' => $ticketB,
            'message' => 'Yetkisiz mesaj',
        ]));
        $this->assertSame(404, $addResp->getStatusCode());

        // 3. Resolve Customer B's ticket -> 404
        $resolveResp = $controller->resolveSupportTicket(Request::create('/api/v1/customer/support-ticket/resolve', 'PATCH', [
            'ticket_id' => $ticketB,
        ]));
        $this->assertSame(404, $resolveResp->getStatusCode());
        $this->assertSame(1, (int) DB::table('tickets')->where('id', $ticketB)->value('status'));
    }

    public function test_customer_a_cannot_toggle_or_delete_customer_b_addresses_idor(): void
    {
        $customerA = Customer::create(['first_name' => 'Ali', 'email' => 'ali2@example.com']);
        $customerB = Customer::create(['first_name' => 'Veli', 'email' => 'veli2@example.com']);

        $addrB = CustomerAddress::create([
            'customer_id' => $customerB->id,
            'title' => 'Veli Ev',
            'is_default' => true,
        ]);

        $repo = Mockery::mock(AddressManageInterface::class);
        $repo->shouldNotReceive('handleDefaultAddress');
        $repo->shouldReceive('getAddressById')->with($addrB->id)->andReturn(null);

        $controller = new CustomerAddressManageController($repo);
        $this->actingAs($customerA, 'api_customer');

        $getResp = $controller->getAddressById(Request::create('/api/v1/customer/address/customer-address', 'GET', ['id' => $addrB->id]));
        $this->assertSame(404, $getResp->getStatusCode());

        $defaultResp = $controller->defaultAddress(Request::create('/api/v1/customer/address/make-default', 'POST', [
            'id' => $addrB->id,
            'is_default' => false,
        ]));
        $this->assertSame(404, $defaultResp->getStatusCode());

        $deleteResp = $controller->deleteAddress(Request::create('/api/v1/customer/address/remove/' . $addrB->id, 'DELETE', ['id' => $addrB->id]));
        $this->assertSame(404, $deleteResp->getStatusCode());
        $this->assertNotNull(CustomerAddress::find($addrB->id));
    }

    public function test_direct_customer_order_and_wallet_payment_status_updates_are_blocked(): void
    {
        $customer = Customer::create(['first_name' => 'Can', 'email' => 'can@example.com']);

        $orderMasterId = DB::table('order_masters')->insertGetId([
            'customer_id' => $customer->id,
            'payment_status' => 'pending',
            'order_amount' => 1500.00,
        ]);

        $wallet = Wallet::create([
            'owner_id' => $customer->id,
            'owner_type' => 'App\\Models\\Customer',
            'balance' => 0,
            'earnings' => 0,
            'withdrawn' => 0,
            'status' => 1,
        ]);

        $tx = WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'amount' => 5000.00,
            'type' => 'credit',
            'purpose' => 'deposit',
            'payment_status' => 'pending',
            'status' => 0,
        ]);

        // 1. Direct order payment status update by customer -> 403
        $this->actingAs($customer, 'api_customer');
        $orderPayCtrl = new OrderPaymentController();
        $orderResp = $orderPayCtrl->orderPaymentStatusUpdate(Request::create('/api/v1/customer/orders/payment-status-update', 'PUT', [
            'order_id' => $orderMasterId,
        ]));
        $this->assertSame(403, $orderResp->getStatusCode());
        $this->assertSame('pending', DB::table('order_masters')->where('id', $orderMasterId)->value('payment_status'));

        // 2. Direct wallet payment status update by customer -> 403 and balance remains 0
        $this->actingAs($customer, 'sanctum');
        $walletCtrl = new WalletCommonController();
        $walletResp = $walletCtrl->paymentStatusUpdate(Request::create('/api/v1/wallet/payment-status-update', 'POST', [
            'wallet_history_id' => $tx->id,
        ]));
        $this->assertSame(403, $walletResp->getStatusCode());
        $this->assertSame(0.0, (float) $wallet->fresh()->balance);

        // 3. Admin confirmation succeeds once, second attempt returns 409 (idempotent)
        $admin = User::create([
            'first_name' => 'Admin',
            'email' => 'admin@sportoonline.com',
            'activity_scope' => 'admin_level',
            'status' => 1,
        ]);
        $this->actingAs($admin, 'sanctum');

        $okResp = $walletCtrl->paymentStatusUpdate(Request::create('/api/v1/wallet/payment-status-update', 'POST', [
            'wallet_history_id' => $tx->id,
            'transaction_ref' => 'ADMIN-REF-1',
        ]));
        $this->assertSame(200, $okResp->getStatusCode());
        $this->assertSame(5000.0, (float) $wallet->fresh()->balance);

        $dupResp = $walletCtrl->paymentStatusUpdate(Request::create('/api/v1/wallet/payment-status-update', 'POST', [
            'wallet_history_id' => $tx->id,
        ]));
        $this->assertSame(409, $dupResp->getStatusCode());
        $this->assertSame(5000.0, (float) $wallet->fresh()->balance);
    }

    public function test_account_hub_isolates_customer_data_separates_assets_and_enforces_seller_bridge_rules(): void
    {
        $customerA = Customer::create([
            'first_name' => 'Ece',
            'last_name' => 'Yilmaz',
            'email' => 'ece@spormagaza.com',
            'personalization_enabled' => true,
            'marketing_consent' => false,
        ]);
        $customerB = Customer::create([
            'first_name' => 'Other',
            'email' => 'other@example.com',
        ]);

        // Orders & refunds for A vs B
        $omA = DB::table('order_masters')->insertGetId(['customer_id' => $customerA->id, 'order_amount' => 450]);
        $omB = DB::table('order_masters')->insertGetId(['customer_id' => $customerB->id, 'order_amount' => 999]);
        $orderA = DB::table('orders')->insertGetId([
            'order_master_id' => $omA,
            'invoice_number' => 'SO-A1',
            'status' => 'shipped',
            'order_amount' => 450,
            'created_at' => now(),
        ]);
        DB::table('orders')->insert([
            'order_master_id' => $omB,
            'invoice_number' => 'SO-B1',
            'status' => 'delivered',
            'order_amount' => 999,
            'created_at' => now(),
        ]);
        DB::table('order_refunds')->insert(['order_id' => $orderA, 'status' => 'pending']);

        // Wallet for A (CustomerObserver creates the initial wallet on Customer::create)
        Wallet::updateOrCreate(
            [
                'owner_id' => $customerA->id,
                'owner_type' => Customer::class,
            ],
            [
                'balance' => 275.50,
                'earnings' => 275.50,
                'withdrawn' => 0,
            ]
        );

        // Pending seller application for Ece's email -> MUST NOT grant seller panel access & MUST hide internal_note
        $sellerUser = User::create([
            'first_name' => 'Ece',
            'email' => 'ece@spormagaza.com',
            'activity_scope' => 'store_level',
            'status' => 0,
        ]);
        SellerApplication::create([
            'tracking_code' => 'SO-BAS-ECE001',
            'user_id' => $sellerUser->id,
            'company_name' => 'Ece Spor Ltd.',
            'bank_iban' => 'TR330006100519786457841326',
            'status' => SellerApplication::STATUS_MISSING_DOCS,
            'admin_note' => 'Vergi levhası gerekli.',
            'internal_note' => 'GIZLI ADMIN NOTU',
            'missing_docs_list' => ['vergi_levhasi'],
        ]);

        $loyaltyMock = Mockery::mock(LoyaltyService::class);
        $loyaltyMock->shouldReceive('balance')->with($customerA->id)->andReturn(1200);
        $loyaltyMock->shouldReceive('pendingBalance')->with($customerA->id)->andReturn(150);

        $controller = new CustomerAccountHubController($loyaltyMock);
        $this->actingAs($customerA, 'api_customer');

        $resp = $controller->overview(Request::create('/api/v1/customer/account-hub', 'GET'));
        $this->assertSame(200, $resp->getStatusCode());
        $data = $resp->getData(true);

        // Isolation & separated assets
        $this->assertSame(1, $data['orders_summary']['total']);
        $this->assertSame(1, $data['orders_summary']['active']);
        $this->assertSame(1, $data['orders_summary']['pending_refunds']);
        $this->assertSame('cash_balance', $data['financial_assets']['wallet']['kind']);
        $this->assertSame(275.5, $data['financial_assets']['wallet']['balance']);
        $this->assertSame('loyalty_points', $data['financial_assets']['loyalty']['kind']);
        $this->assertSame(1200, $data['financial_assets']['loyalty']['available_points']);

        // Seller bridge: pending application MUST NOT grant panel access or leak internal_note
        $this->assertSame('application_in_progress', $data['seller_bridge']['state']);
        $this->assertFalse($data['seller_bridge']['can_access_seller_panel']);
        $this->assertSame('SO-BAS-ECE001', $data['seller_bridge']['application']['tracking_code']);
        $this->assertArrayNotHasKey('internal_note', $data['seller_bridge']['application']);
        $this->assertSame('TR33******************1326', $data['seller_bridge']['application']['masked_iban']);

        // Approve seller + activate store -> bridge upgrades to active_seller
        $sellerUser->update(['status' => 1]);
        SellerApplication::where('user_id', $sellerUser->id)->update(['status' => SellerApplication::STATUS_APPROVED]);
        DB::table('stores')->insert([
            'store_seller_id' => $sellerUser->id,
            'name' => 'Ece Spor Mağazası',
            'slug' => 'ece-spor',
            'status' => 1,
        ]);

        $respApproved = $controller->overview(Request::create('/api/v1/customer/account-hub', 'GET'));
        $approvedData = $respApproved->getData(true);
        $this->assertSame('active_seller', $approvedData['seller_bridge']['state']);
        $this->assertTrue($approvedData['seller_bridge']['can_access_seller_panel']);
        $this->assertCount(1, $approvedData['seller_bridge']['stores']);

        // Preferences opt-out independently
        $prefResp = $controller->updatePreferences(Request::create('/api/v1/customer/account-hub/preferences', 'PATCH', [
            'personalization_enabled' => false,
            'marketing_consent' => true,
        ]));
        $this->assertSame(200, $prefResp->getStatusCode());
        $prefs = $prefResp->getData(true)['preferences'];
        $this->assertFalse($prefs['personalization_enabled']);
        $this->assertTrue($prefs['marketing_consent']);
    }
}
