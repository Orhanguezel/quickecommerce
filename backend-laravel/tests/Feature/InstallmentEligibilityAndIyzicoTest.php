<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Admin\AdminInstallmentController;
use App\Http\Controllers\Api\V1\InstallmentController;
use App\Models\OrderMaster;
use App\Models\Product;
use App\Services\IyzicoService;
use App\Services\Payment\InstallmentEligibilityService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Iyzipay\Model\InstallmentDetail;
use Iyzipay\Model\InstallmentInfo;
use Iyzipay\Model\InstallmentPrice;
use Mockery;
use Tests\TestCase;

class InstallmentEligibilityAndIyzicoTest extends TestCase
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
        Cache::flush();

        Schema::create('product_category', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->string('category_name');
            $table->string('category_slug')->unique();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
        });

        // Product's global scope checks store eligibility, including subscription limits.
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('subscription_type')->default('commission');
            $table->softDeletes();
        });
        Schema::create('store_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->boolean('status');
            $table->date('expire_date');
            $table->unsignedInteger('order_limit');
        });
        DB::table('stores')->insert([['id' => 1], ['id' => 2], ['id' => 3]]);

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('store_id')->default(1);
            $table->unsignedBigInteger('category_id')->nullable();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->decimal('price', 12, 2)->default(0);
            $table->decimal('special_price', 12, 2)->nullable();
            $table->tinyInteger('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_masters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id')->default(1);
            $table->string('payment_gateway')->nullable();
            $table->string('payment_status')->nullable();
            $table->decimal('order_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_master_id');
            $table->unsignedBigInteger('store_id')->default(1);
            $table->timestamps();
        });

        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
            $table->timestamps();
        });

        $this->applyInstallmentMigration();
    }

    private function applyInstallmentMigration(): void
    {
        $migration = require database_path('migrations/2026_12_19_190000_add_installment_rules_to_catalog_and_orders.php');
        $migration->up();
    }

    public function test_migration_seeds_only_unset_rules_and_preserves_audited_orders_on_replay(): void
    {
        DB::table('product_category')->insert([
            ['category_name' => 'A', 'category_slug' => 'spor-beslenmesi', 'installment_allowed' => null],
            ['category_name' => 'B', 'category_slug' => 'market', 'installment_allowed' => true],
            ['category_name' => 'C', 'category_slug' => 'other', 'installment_allowed' => null],
        ]);
        DB::table('order_masters')->insert(['id' => 6, 'installment_count' => 3, 'installment_fee_amount' => 20]);

        $this->applyInstallmentMigration();
        $this->applyInstallmentMigration();

        $rows = DB::table('product_category')->get()->keyBy('category_slug');
        $this->assertSame(0, $rows['spor-beslenmesi']->installment_allowed);
        $this->assertSame(1, $rows['spor-beslenmesi']->max_installment);
        $this->assertSame(1, $rows['market']->installment_allowed);
        $this->assertNull($rows['other']->installment_allowed);
        $order = DB::table('order_masters')->find(6);
        $this->assertSame(3, $order->installment_count);
        $this->assertSame(20.0, (float) $order->installment_fee_amount);
    }

    public function test_bddk_restricted_root_category_propagates_to_descendants_and_cannot_be_bypassed(): void
    {
        DB::table('product_category')->insert([
            [
                'id' => 10,
                'parent_id' => null,
                'category_name' => 'Spor Beslenmesi',
                'category_slug' => 'spor-beslenmesi',
                'status' => 1,
                'installment_allowed' => false,
                'max_installment' => 1,
                'installment_note' => 'BDDK gıda ve spor beslenmesi kısıtı.',
            ],
            [
                'id' => 11,
                'parent_id' => 10,
                'category_name' => 'Protein Tozu',
                'category_slug' => 'protein-tozu',
                'status' => 1,
                'installment_allowed' => true,
                'max_installment' => 6,
                'installment_note' => null,
            ],
        ]);

        DB::table('products')->insert([
            'id' => 100,
            'store_id' => 1,
            'category_id' => 11,
            'name' => 'Whey Protein 2kg',
            'slug' => 'whey-protein-2kg',
            'installment_allowed' => true,
            'max_installment' => 9,
        ]);

        $service = new InstallmentEligibilityService(Mockery::mock(IyzicoService::class));

        $catRule = $service->resolveForCategory(11);
        $this->assertFalse($catRule['allowed']);
        $this->assertSame(1, $catRule['max_installment']);
        $this->assertSame('Spor Beslenmesi', $catRule['source_category_name']);
        $this->assertTrue($catRule['inherited']);

        $product = Product::findOrFail(100);
        $prodRule = $service->resolveForProduct($product);
        $this->assertFalse($prodRule['allowed']);
        $this->assertSame([1], $prodRule['enabled_installments']);
        $this->assertSame('BDDK gıda ve spor beslenmesi kısıtı.', $prodRule['reason']);
    }

    public function test_eligible_category_hierarchy_and_product_narrowing_override(): void
    {
        DB::table('product_category')->insert([
            [
                'id' => 20,
                'parent_id' => null,
                'category_name' => 'Fitness & Egzersiz',
                'category_slug' => 'fitness-egzersiz',
                'status' => 1,
                'installment_allowed' => true,
                'max_installment' => 12,
                'installment_note' => null,
            ],
            [
                'id' => 21,
                'parent_id' => 20,
                'category_name' => 'Kardiyo Ekipmanları',
                'category_slug' => 'kardiyo-ekipmanlari',
                'status' => 1,
                'installment_allowed' => null,
                'max_installment' => 6,
                'installment_note' => null,
            ],
        ]);

        DB::table('products')->insert([
            [
                'id' => 201,
                'store_id' => 1,
                'category_id' => 20,
                'name' => 'Dambıl Seti',
                'slug' => 'dambil-seti',
                'installment_allowed' => null,
                'max_installment' => null,
            ],
            [
                'id' => 202,
                'store_id' => 2,
                'category_id' => 21,
                'name' => 'Koşu Bandı',
                'slug' => 'kosu-bandi',
                'installment_allowed' => null,
                'max_installment' => 3,
            ],
            [
                'id' => 203,
                'store_id' => 2,
                'category_id' => 20,
                'name' => 'Kampanyalı Tek Çekim Ürün',
                'slug' => 'kampanyali-tek-cekim',
                'installment_allowed' => false,
                'max_installment' => 1,
            ],
        ]);

        $service = new InstallmentEligibilityService(Mockery::mock(IyzicoService::class));

        $r1 = $service->resolveForProduct(Product::findOrFail(201));
        $this->assertTrue($r1['allowed']);
        $this->assertSame(12, $r1['max_installment']);
        $this->assertSame(range(1, 12), $r1['enabled_installments']);

        $r2 = $service->resolveForProduct(Product::findOrFail(202));
        $this->assertTrue($r2['allowed']);
        $this->assertSame(3, $r2['max_installment']);
        $this->assertSame([1, 2, 3], $r2['enabled_installments']);
        $this->assertSame('product', $r2['source']);

        $r3 = $service->resolveForProduct(Product::findOrFail(203));
        $this->assertFalse($r3['allowed']);
        $this->assertSame([1], $r3['enabled_installments']);
        $this->assertSame('product', $r3['source']);
    }

    public function test_mixed_multi_seller_basket_applies_strictest_intersection_and_order_master_resolution(): void
    {
        DB::table('product_category')->insert([
            [
                'id' => 30,
                'parent_id' => null,
                'category_name' => 'Outdoor & Kamp',
                'category_slug' => 'outdoor-kamp',
                'status' => 1,
                'installment_allowed' => true,
                'max_installment' => 9,
                'installment_note' => null,
            ],
            [
                'id' => 31,
                'parent_id' => null,
                'category_name' => 'Spor Giyim',
                'category_slug' => 'spor-giyim',
                'status' => 1,
                'installment_allowed' => true,
                'max_installment' => 6,
                'installment_note' => null,
            ],
            [
                'id' => 32,
                'parent_id' => null,
                'category_name' => 'Spor Beslenmesi',
                'category_slug' => 'spor-beslenmesi',
                'status' => 1,
                'installment_allowed' => false,
                'max_installment' => 1,
                'installment_note' => 'BDDK gıda kısıtı',
            ],
        ]);

        DB::table('products')->insert([
            ['id' => 301, 'store_id' => 1, 'category_id' => 30, 'name' => 'Çadır', 'slug' => 'cadir'],
            ['id' => 302, 'store_id' => 2, 'category_id' => 31, 'name' => 'Koşu Ayakkabısı', 'slug' => 'kosu-ayakkabisi'],
            ['id' => 303, 'store_id' => 3, 'category_id' => 32, 'name' => 'Kreatin', 'slug' => 'kreatin'],
        ]);

        $service = new InstallmentEligibilityService(Mockery::mock(IyzicoService::class));

        // 2 eligible products across 2 sellers -> intersection is min(9, 6) = 6
        $eligibleBasket = $service->resolveForProducts(Product::whereIn('id', [301, 302])->get());
        $this->assertTrue($eligibleBasket['allowed']);
        $this->assertSame(6, $eligibleBasket['max_installment']);
        $this->assertSame([1, 2, 3, 4, 5, 6], $eligibleBasket['enabled_installments']);
        $this->assertSame([], $eligibleBasket['restricted_items']);

        // Mixed basket with restricted supplement -> single payment only
        $mixedBasket = $service->resolveForProducts(Product::whereIn('id', [301, 303])->get());
        $this->assertFalse($mixedBasket['allowed']);
        $this->assertSame(1, $mixedBasket['max_installment']);
        $this->assertSame([1], $mixedBasket['enabled_installments']);
        $this->assertCount(1, $mixedBasket['restricted_items']);
        $this->assertSame(303, $mixedBasket['restricted_items'][0]['product_id']);

        // Resolve via OrderMaster across multiple vendor orders
        DB::table('order_masters')->insert(['id' => 501, 'customer_id' => 9, 'order_amount' => 2500.00]);
        DB::table('orders')->insert([
            ['id' => 601, 'order_master_id' => 501, 'store_id' => 1],
            ['id' => 602, 'order_master_id' => 501, 'store_id' => 3],
        ]);
        DB::table('order_details')->insert([
            ['order_id' => 601, 'product_id' => 301],
            ['order_id' => 602, 'product_id' => 303],
        ]);

        $orderRule = $service->resolveForOrderMaster(OrderMaster::findOrFail(501));
        $this->assertFalse($orderRule['allowed']);
        $this->assertSame([1], $orderRule['enabled_installments']);
    }

    public function test_http_and_order_recheck_keep_single_payment_if_a_line_cannot_be_resolved(): void
    {
        $this->app->instance(IyzicoService::class, Mockery::mock(IyzicoService::class));
        DB::table('products')->insert(['id' => 501, 'name' => 'Test', 'slug' => 'test-product']);

        $this->getJson('/api/v1/products/test-product/installments')->assertUnprocessable();
        $this->getJson('/api/v1/products/unknown/installments')->assertNotFound();
        $this->getJson('/api/v1/admin/installments/categories')->assertUnauthorized();
        $this->postJson('/api/v1/checkout/installment-eligibility', ['product_ids' => []])
            ->assertUnprocessable();
        $this->postJson('/api/v1/checkout/installment-eligibility', ['product_ids' => [501, 501]])
            ->assertOk()->assertJsonPath('eligible', true);
        $this->postJson('/api/v1/checkout/installment-eligibility', [
            'product_ids' => [501, 999],
            'total_amount' => 40,
        ])->assertOk()->assertJsonPath('eligible', false)->assertJsonPath('enabled_installments', [1]);

        DB::table('order_masters')->insert(['id' => 701]);
        DB::table('orders')->insert(['id' => 801, 'order_master_id' => 701]);
        DB::table('order_details')->insert([
            ['order_id' => 801, 'product_id' => 501],
            ['order_id' => 801, 'product_id' => 999],
        ]);
        $orderRule = app(InstallmentEligibilityService::class)->resolveForOrderMaster(OrderMaster::findOrFail(701));
        $this->assertSame([1], $orderRule['enabled_installments']);
    }

    public function test_installment_routes_require_catalog_and_report_permissions(): void
    {
        $routes = app('router')->getRoutes();
        $category = 'permission:' . \App\Enums\PermissionKey::ADMIN_PRODUCT_CATEGORY_LIST->value;
        $product = 'permission:' . \App\Enums\PermissionKey::ADMIN_PRODUCTS_MANAGE->value;
        $report = 'permission:' . \App\Enums\PermissionKey::ADMIN_ORDERS_ALL->value;
        $this->assertContains($category, $routes->match(Request::create('/api/v1/admin/installments/categories/1', 'PUT'))->middleware());
        $this->assertContains($product, $routes->match(Request::create('/api/v1/admin/installments/products/1', 'PUT'))->middleware());
        $reportMiddleware = $routes->match(Request::create('/api/v1/admin/installments/categories'))->middleware();
        $this->assertContains($category, $reportMiddleware);
        $this->assertContains($report, $reportMiddleware);
    }

    public function test_cycle_safe_ancestor_lookup_does_not_infinite_loop(): void
    {
        DB::table('product_category')->insert([
            ['id' => 40, 'parent_id' => 41, 'category_name' => 'A', 'category_slug' => 'cycle-a', 'status' => 1],
            ['id' => 41, 'parent_id' => 40, 'category_name' => 'B', 'category_slug' => 'cycle-b', 'status' => 1],
        ]);

        $service = new InstallmentEligibilityService(Mockery::mock(IyzicoService::class));
        $rule = $service->resolveForCategory(40);
        $this->assertTrue($rule['allowed']);
        $this->assertSame(InstallmentEligibilityService::DEFAULT_MAX_INSTALLMENT, $rule['max_installment']);
    }

    public function test_fetch_iyzico_options_filters_max_installment_and_never_fabricates_single_payment(): void
    {
        $iyzicoMock = Mockery::mock(IyzicoService::class);
        $iyzicoMock->shouldReceive('retrieveInstallmentInfo')
            ->once()
            ->with('1000.00', '552608')
            ->andReturn($this->makeIyzicoInstallmentInfo([
                ['number' => 1, 'monthly' => 1000.00, 'total' => 1000.00],
                ['number' => 3, 'monthly' => 350.00, 'total' => 1050.00],
                ['number' => 6, 'monthly' => 185.00, 'total' => 1110.00],
                ['number' => 9, 'monthly' => 130.00, 'total' => 1170.00],
            ]));

        $service = new InstallmentEligibilityService($iyzicoMock);
        $matrix = $service->fetchIyzicoOptions(1000.0, 6, '5526-0811');

        $this->assertTrue($matrix['provider_available']);
        $this->assertTrue($matrix['provider_supports_installments']);
        $this->assertSame(6, $matrix['max_installment']);
        $this->assertCount(1, $matrix['card_families']);
        $numbers = array_column($matrix['card_families'][0]['options'], 'installment_number');
        $this->assertSame([1, 3, 6], $numbers);
        $this->assertSame(50.0, $matrix['card_families'][0]['options'][1]['fee_amount']);

        // Single-payment-only merchant response must stay truthful (no fabricated installments)
        Cache::flush();
        $singleMock = Mockery::mock(IyzicoService::class);
        $singleMock->shouldReceive('retrieveInstallmentInfo')
            ->once()
            ->with('1000.00', null)
            ->andReturn($this->makeIyzicoInstallmentInfo([
                ['number' => 1, 'monthly' => 1000.00, 'total' => 1000.00],
            ]));

        $singleService = new InstallmentEligibilityService($singleMock);
        $singleMatrix = $singleService->fetchIyzicoOptions(1000.0, 12, null);
        $this->assertTrue($singleMatrix['provider_available']);
        $this->assertFalse($singleMatrix['provider_supports_installments']);
        $this->assertSame(1, $singleMatrix['max_installment']);
        $this->assertNotNull($singleMatrix['notice']);

        // Restricted product (max=1) must never hit iyzico API
        $neverCalled = Mockery::mock(IyzicoService::class);
        $neverCalled->shouldNotReceive('retrieveInstallmentInfo');
        $restrictedService = new InstallmentEligibilityService($neverCalled);
        $restrictedMatrix = $restrictedService->fetchIyzicoOptions(500.0, 1, null);
        $this->assertFalse($restrictedMatrix['provider_supports_installments']);
        $this->assertSame([], $restrictedMatrix['card_families']);

        // Provider error fallback
        Cache::flush();
        $failingMock = Mockery::mock(IyzicoService::class);
        $failingMock->shouldReceive('retrieveInstallmentInfo')
            ->once()
            ->andThrow(new \RuntimeException('iyzico timeout'));
        $failingService = new InstallmentEligibilityService($failingMock);
        $errorMatrix = $failingService->fetchIyzicoOptions(500.0, 6, null);
        $this->assertFalse($errorMatrix['provider_available']);
        $this->assertFalse($errorMatrix['provider_supports_installments']);
        $this->assertSame([], $errorMatrix['card_families']);
    }

    public function test_public_installment_controller_and_admin_rule_controller_endpoints(): void
    {
        DB::table('product_category')->insert([
            [
                'id' => 50,
                'parent_id' => null,
                'category_name' => 'Fitness',
                'category_slug' => 'fitness',
                'status' => 1,
                'installment_allowed' => true,
                'max_installment' => 6,
                'installment_note' => null,
            ],
        ]);
        DB::table('products')->insert([
            [
                'id' => 500,
                'store_id' => 1,
                'category_id' => 50,
                'name' => 'Kettlebell 16kg',
                'slug' => 'kettlebell-16kg',
            ],
        ]);
        DB::table('product_variants')->insert([
            [
                'product_id' => 500,
                'price' => 1200.00,
                'special_price' => 950.00,
                'status' => 1,
            ],
        ]);
        DB::table('order_masters')->insert([
            [
                'id' => 700,
                'customer_id' => 1,
                'payment_gateway' => 'iyzico',
                'payment_status' => 'paid',
                'order_amount' => 1000.00,
                'paid_amount' => 1050.00,
                'installment_count' => 3,
                'installment_fee_amount' => 50.00,
                'card_family' => 'Bonus',
                'card_association' => 'MASTER_CARD',
                'bin_number' => '552608',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $iyzicoMock = Mockery::mock(IyzicoService::class);
        $iyzicoMock->shouldReceive('retrieveInstallmentInfo')
            ->andReturn($this->makeIyzicoInstallmentInfo([
                ['number' => 1, 'monthly' => 950.00, 'total' => 950.00],
                ['number' => 3, 'monthly' => 330.00, 'total' => 990.00],
            ]));

        $service = new InstallmentEligibilityService($iyzicoMock);
        $publicController = new InstallmentController($service);

        $pdpResp = $publicController->productInstallments(
            Request::create('/api/v1/products/kettlebell-16kg/installments', 'GET'),
            'kettlebell-16kg'
        );
        $this->assertSame(200, $pdpResp->getStatusCode());
        $pdpData = $pdpResp->getData(true);
        $this->assertTrue($pdpData['eligible']);
        $this->assertSame(6, $pdpData['max_installment']);
        $this->assertSame(950.0, (float) $pdpData['iyzico']['price']);

        $checkoutResp = $publicController->checkoutEligibility(
            Request::create('/api/v1/checkout/installment-eligibility', 'POST', [
                'product_ids' => [500],
                'total_amount' => 950.00,
            ])
        );
        $this->assertSame(200, $checkoutResp->getStatusCode());
        $this->assertTrue($checkoutResp->getData(true)['eligible']);

        // Admin index + category rule block (forces max_installment=1)
        $adminController = new AdminInstallmentController($service);
        $indexResp = $adminController->index(Request::create('/api/v1/admin/installments/categories', 'GET'));
        $indexData = $indexResp->getData(true);
        $this->assertCount(1, $indexData['categories']);
        $this->assertCount(1, $indexData['report']['by_installment']);
        $this->assertSame(3, (int) $indexData['report']['by_installment'][0]['installment_count']);

        $updateResp = $adminController->updateCategoryRule(
            Request::create('/api/v1/admin/installments/categories/50', 'PUT', [
                'installment_allowed' => false,
                'max_installment' => 9,
                'installment_note' => 'Manuel kısıt',
            ]),
            50
        );
        $this->assertSame(200, $updateResp->getStatusCode());
        $updated = $updateResp->getData(true)['data'];
        $this->assertFalse($updated['installment_allowed']);
        $this->assertSame(1, $updated['max_installment']);
        $this->assertFalse($updated['effective']['allowed']);
    }

    /**
     * @param  array<int, array{number: int, monthly: float, total: float}>  $prices
     */
    private function makeIyzicoInstallmentInfo(array $prices): InstallmentInfo
    {
        $installmentPrices = [];
        foreach ($prices as $p) {
            $ip = new InstallmentPrice();
            $ip->setInstallmentNumber($p['number']);
            $ip->setInstallmentPrice((string) $p['monthly']);
            $ip->setTotalPrice((string) $p['total']);
            $installmentPrices[] = $ip;
        }

        $detail = new InstallmentDetail();
        $detail->setCardFamilyName('Bonus');
        $detail->setBankName('Garanti BBVA');
        $detail->setCardType('CREDIT_CARD');
        $detail->setCardAssociation('MASTER_CARD');
        $detail->setCommercial(0);
        $detail->setInstallmentPrices($installmentPrices);

        $info = new InstallmentInfo();
        $info->setStatus('success');
        $info->setInstallmentDetails([$detail]);

        return $info;
    }
}
