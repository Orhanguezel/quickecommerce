<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Admin\AdminAbandonedCartController;
use App\Mail\AbandonedCartReminderMail;
use App\Models\AbandonedCart;
use App\Services\AbandonedCartRecoveryOffer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AbandonedCartRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.key' => 'test-key']);
        DB::purge('sqlite');

        foreach ([
            '2026_04_24_000001_create_abandoned_carts_table.php',
            '2025_01_01_085646_create_coupon_lines_table.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }
        Schema::table('abandoned_carts', function (Blueprint $table) {
            $table->unsignedBigInteger('recovered_order_master_id')->nullable();
            $table->string('recovery_variant')->nullable();
        });
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->softDeletes();
        });
        Schema::create('order_masters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('cart_session_id')->nullable();
            $table->boolean('is_test')->default(false);
            $table->string('payment_status');
            $table->string('coupon_code')->nullable();
            $table->decimal('order_amount')->default(0);
            $table->decimal('coupon_discount_amount_admin')->default(0);
            $table->timestamps();
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_master_id');
            $table->string('status');
        });
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->boolean('status');
        });
    }

    public function test_private_offer_is_only_rendered_in_the_third_reminder_and_redeemable_once(): void
    {
        DB::table('coupons')->insert(['id' => 1, 'title' => 'Sepet indirimi', 'status' => 1]);
        DB::table('coupon_lines')->insert([
            'coupon_id' => 1, 'coupon_code' => AbandonedCartRecoveryOffer::LEGACY_CODE,
            'discount_type' => 'percentage', 'discount' => 5, 'min_order_value' => 1000,
            'max_discount' => 150, 'start_date' => now()->subDay(), 'end_date' => now()->addDay(), 'status' => 1,
        ]);
        $cart = AbandonedCart::create([
            'customer_id' => 20, 'items_snapshot' => [], 'cart_total' => 2500, 'currency_code' => 'TRY',
            'first_reminded_at' => now()->subDays(2), 'second_reminded_at' => now()->subDay(),
        ]);
        $offers = app(AbandonedCartRecoveryOffer::class);
        $offer = $offers->forThirdReminder($cart);
        $this->assertNotNull($offer);
        $this->assertSame($offer->id, $offers->forThirdReminder($cart)?->id);
        foreach ([1, 2] as $stage) {
            $mail = new AbandonedCartReminderMail($cart, $stage, 'https://sportoonline.com', $offer);
            $this->assertStringNotContainsString($offer->coupon_code, $mail->render());
        }
        $mail = new AbandonedCartReminderMail($cart, 3, 'https://sportoonline.com', $offer);
        $this->assertStringContainsString('Sepetinize özel %5 indirim', $mail->render());
        $this->assertStringContainsString($offer->coupon_code, $mail->render());
        $this->assertFalse(applyCoupon(AbandonedCartRecoveryOffer::LEGACY_CODE, 2500, 20)['success']);
        $this->assertFalse(applyCoupon($offer->coupon_code, 2500, 21)['success']);
        $this->assertSame(125.0, applyCoupon($offer->coupon_code, 2500, 20)['discount_amount']);
        $this->assertFalse(applyCoupon($offer->coupon_code, 2500, 20)['success']);
        $this->assertNull($offers->forThirdReminder($cart));
    }

    public function test_admin_distinguishes_paid_links_unverified_markers_and_pending_orders(): void
    {
        DB::table('order_masters')->insert([
            ['id' => 41, 'customer_id' => 20, 'payment_status' => 'paid', 'created_at' => now(), 'order_amount' => 2350],
            ['id' => 42, 'customer_id' => 21, 'payment_status' => 'pending', 'created_at' => now(), 'order_amount' => 2500],
        ]);
        DB::table('orders')->insert([
            ['id' => 61, 'order_master_id' => 41, 'status' => 'confirmed'],
            ['id' => 62, 'order_master_id' => 42, 'status' => 'pending'],
        ]);
        $cart = ['items_snapshot' => [], 'last_activity_at' => now()->subDays(3), 'abandoned_at' => now()->subDays(3)];
        $paid = AbandonedCart::create($cart + [
            'customer_id' => 20, 'recovered_at' => now(), 'recovered_order_master_id' => 41,
            'first_reminded_at' => now()->subDay(), 'recovery_variant' => 'message_a',
        ]);
        $pending = AbandonedCart::create($cart + ['customer_id' => 21]);
        $unverified = AbandonedCart::create($cart + ['customer_id' => 22, 'recovered_at' => now()]);
        DB::table('abandoned_carts')->update(['created_at' => now()->subDays(3)]);

        $controller = app(AdminAbandonedCartController::class);
        $rows = collect($controller->index(Request::create('/'))->getData(true)['data']['data'])->keyBy('id');
        $this->assertSame('recovered', $rows[$paid->id]['stage']);
        $this->assertSame(61, $rows[$paid->id]['order']['detail_id']);
        $this->assertSame('pending', $rows[$pending->id]['order']['payment_status']);
        $this->assertFalse($rows[$pending->id]['order']['linked']);
        $this->assertSame('recovery_unverified', $rows[$unverified->id]['stage']);
        $this->assertNull($rows[$unverified->id]['order']);
        $this->assertFalse(AbandonedCart::whereKey($pending->id)->withoutSubsequentCheckout()->exists());
        $stats = $controller->stats(Request::create('/'))->getData(true)['data'];
        $this->assertSame(1, $stats['recovered_after_reminder']);
        $this->assertEquals(2350, $stats['net_recovered_value']);
        $this->assertSame(1, $stats['variants'][0]['recovered']);
    }
}
