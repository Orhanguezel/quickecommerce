<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Customer\CustomerLoyaltyController;
use App\Models\Customer;
use App\Models\LoyaltyPointTransaction;
use App\Models\Order;
use App\Models\OrderMaster;
use App\Models\Product;
use App\Models\Review;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class LoyaltyReviewRewardsTest extends TestCase
{
    private string $originalStorage;
    private string $settingsStorage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalStorage = storage_path();
        $this->settingsStorage = sys_get_temp_dir() . '/loyalty-test-' . bin2hex(random_bytes(6));
        mkdir($this->settingsStorage);
        touch($this->settingsStorage . '/installed');
        $this->app->useStoragePath($this->settingsStorage);

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('customers', fn (Blueprint $table) => $table->id());
        DB::table('customers')->insert(['id' => 101]);
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->string('status');
            $table->softDeletes();
        });

        foreach (glob(database_path('migrations/*loyalty_point_transactions*.php')) as $migration) {
            (require $migration)->up();
        }

        $this->setting('enabled', 'on');
        $this->setting('hold_days', '14');
        $this->setting('min_redeem_points', '50');
    }

    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->originalStorage);
        unlink($this->settingsStorage . '/installed');
        rmdir($this->settingsStorage);
        parent::tearDown();
    }

    private function setting(string $setting, string $value): void
    {
        Cache::put('com_loyalty_' . $setting . '_' . app()->getLocale(), $value);
    }

    private function review(int $product, int $rating, ?string $images = null): Review
    {
        return new Review([
            'customer_id' => 101,
            'reviewable_type' => Product::class,
            'reviewable_id' => $product,
            'rating' => $rating,
            'images' => $images,
            'status' => 'approved',
        ]);
    }

    public function test_zero_bonus_is_neither_advertised_nor_awarded(): void
    {
        $loyalty = app(LoyaltyService::class);
        $this->assertSame(2000, $loyalty->reviewBonusPoints(true));
        $this->assertSame(1000, $loyalty->reviewBonusPoints(false));

        $this->setting('review_bonus_with_image', '0');
        $this->setting('review_bonus_no_image', '0');
        $this->setting('voucher_min_order', '0');
        $campaign = app(CustomerLoyaltyController::class)->campaign()->getData(true)['data'];

        $this->assertSame(0, $campaign['review_bonus_with_image']);
        $this->assertSame(0, $campaign['review_bonus_no_image']);
        $this->assertSame(0, $campaign['voucher_min_order']);
        $this->assertNull($loyalty->awardForApprovedReview($this->review(5, 1, '34')));
        $this->assertNull($loyalty->awardForApprovedReview($this->review(6, 5)));
        $this->assertSame(0, LoyaltyPointTransaction::count());
    }

    public function test_review_points_match_campaign_regardless_of_stars_and_are_awarded_once_per_product(): void
    {
        $this->setting('review_bonus_with_image', '25');
        $this->setting('review_bonus_no_image', '11');
        $campaign = app(CustomerLoyaltyController::class)->campaign()->getData(true)['data'];
        $this->assertSame(0.25, $campaign['review_bonus_with_image_value']);
        $this->assertSame(0.11, $campaign['review_bonus_no_image_value']);
        $this->assertSame(0.5, $campaign['min_redeem_value']);

        $loyalty = app(LoyaltyService::class);
        $oneStar = $loyalty->awardForApprovedReview($this->review(5, 1, '34'));
        $fiveStars = $loyalty->awardForApprovedReview($this->review(6, 5, '35'));
        $withoutImage = $loyalty->awardForApprovedReview($this->review(7, 3));

        $this->assertSame(25, $oneStar?->points);
        $this->assertSame(25, $fiveStars?->points);
        $this->assertSame(11, $withoutImage?->points);
        $this->assertSame(now()->addDays(14)->toDateString(), $oneStar->available_at->toDateString());
        $this->assertNull($loyalty->awardForApprovedReview($this->review(5, 5)));
        $this->assertSame(61, $loyalty->pendingBalance(101));
        $this->assertSame(0, $loyalty->balance(101));
    }

    public function test_checkout_discounts_block_both_earnings_across_packages(): void
    {
        $loyalty = app(LoyaltyService::class);

        foreach (['coupon_discount_amount_admin', 'flash_discount_amount_admin'] as $field) {
            $order = new Order(['order_amount' => 100]);
            $order->id = 10;
            $order->setRelation('orderMaster', new OrderMaster(['customer_id' => 101, $field => 5]));
            $review = $this->review(5, 5);
            $review->setRelation('order', $order);

            $this->assertNull($loyalty->awardForDeliveredOrder($order));
            $this->assertNull($loyalty->awardForApprovedReview($review));
        }
        $this->assertSame(0, LoyaltyPointTransaction::count());

        $order = new Order(['order_amount' => 100, 'product_discount_amount' => 5]);
        $order->id = 10;
        $order->setRelation('orderMaster', new OrderMaster(['customer_id' => 101]));

        $this->assertSame(100, $loyalty->awardForDeliveredOrder($order)?->points);
    }

    public function test_points_cannot_be_spent_on_a_zero_value_voucher(): void
    {
        $this->setting('redeem_points_per_unit', '10000');
        $this->setting('redeem_value', '0.01');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('İndirim çeki oluşturmak için daha fazla puan girin.');

        app(LoyaltyService::class)->redeem(new Customer, 50);
    }
}
