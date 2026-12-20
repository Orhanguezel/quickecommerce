<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Customer\CustomerOrderController;
use App\Http\Controllers\Api\V1\Customer\CustomerReviewManageController;
use App\Http\Requests\ReviewRequest;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class CustomerOrderCenterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        // FeedbackNotificationService looks up an admin when a review is created.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('activity_scope');
            $table->softDeletes();
        });
        Schema::create('order_masters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
        });
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_master_id');
            $table->unsignedBigInteger('store_id');
            $table->string('status');
            $table->string('order_type')->default('regular');
            $table->string('invoice_number')->nullable();
            $table->timestamps();
        });
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('stores', fn (Blueprint $table) => $table->id());
        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id');
        });
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            foreach (['customer_id', 'order_id', 'store_id', 'reviewable_id'] as $identifier) {
                $table->unsignedBigInteger($identifier);
            }
            $table->string('reviewable_type');
            $table->string('review');
            $table->string('images')->nullable();
            $table->unsignedInteger('rating');
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('order_masters')->insert([['id' => 1, 'customer_id' => 101], ['id' => 2, 'customer_id' => 102]]);
        DB::table('orders')->insert([
            ['id' => 10, 'order_master_id' => 1, 'store_id' => 7, 'status' => 'delivered', 'invoice_number' => 'SO-OWNER'],
            ['id' => 11, 'order_master_id' => 2, 'store_id' => 7, 'status' => 'delivered', 'invoice_number' => 'SO-OUTSIDE'],
            ['id' => 12, 'order_master_id' => 1, 'store_id' => 7, 'status' => 'shipped', 'invoice_number' => 'SO-SHIPPED'],
        ]);
        DB::table('stores')->insert([['id' => 7], ['id' => 8]]);
        DB::table('products')->insert([['id' => 15, 'name' => 'Sipariş ürünü'], ['id' => 16, 'name' => 'Başka ürün']]);
        DB::table('order_details')->insert(['order_id' => 10, 'product_id' => 15]);
        $customer = new Customer;
        $customer->id = 101;
        $this->actingAs($customer, 'api_customer');
    }

    private function submit(string $type, int $target, int $order = 10, int $store = 7)
    {
        $data = ['order_id' => $order, 'store_id' => $store, 'reviewable_type' => $type, 'reviewable_id' => $target,
            'review' => 'Sipariş deneyimim', 'rating' => 4];
        $request = ReviewRequest::create('/customer/review/add', 'POST', $data);
        $request->setValidator(Validator::make($data, $request->rules()));

        return app(CustomerReviewManageController::class)->submitReview($request);
    }

    public function test_order_review_targets_belong_to_the_customer_and_delivered_order(): void
    {
        $this->assertSame(404, $this->submit('store', 7, 11)->getStatusCode());
        $this->assertSame(422, $this->submit('store', 7, 12)->getStatusCode());
        $this->assertSame(422, $this->submit('store', 8)->getStatusCode());
        $this->assertSame(422, $this->submit('store', 8, 10, 8)->getStatusCode());
        $this->assertSame(422, $this->submit('product', 16)->getStatusCode());
        $this->assertSame(200, $this->submit('product', 15)->getStatusCode());
        $this->assertSame(200, $this->submit('store', 7)->getStatusCode());
        $this->assertSame(422, $this->submit('store', 7)->getStatusCode());
        $this->assertSame([Product::class, Store::class], Review::orderBy('id')->pluck('reviewable_type')->all());
    }

    public function test_invoice_and_product_search_stay_scoped_to_the_current_customer(): void
    {
        $controller = app(CustomerOrderController::class);
        $response = $controller->myOrders(Request::create('/customer/orders', 'GET', ['search' => 'SO-OUTSIDE']));
        $this->assertSame([], $response->getData(true)['data']);
        $response = $controller->myOrders(Request::create('/customer/orders', 'GET', ['group' => 'shipping', 'search' => 'Sipariş ürünü']));
        $this->assertSame([], $response->getData(true)['data']);
    }
}
