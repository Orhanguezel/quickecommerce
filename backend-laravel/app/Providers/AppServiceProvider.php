<?php

namespace App\Providers;

use App\Interfaces\DynamicFieldOptionInterface;
use App\Interfaces\InventoryManageInterface;
use App\Models\Customer;
use App\Models\Banner;
use App\Models\FlashSale;
use App\Models\FlashSaleProduct;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductBrand;
use App\Models\ProductCategory;
use App\Models\ProductVariant;
use App\Models\Slider;
use App\Models\Store;
use App\Models\User;
use Modules\Blog\app\Models\Blog;
use App\Observers\CustomerObserver;
use App\Observers\OrderObserver;
use App\Observers\PublicCatalogCacheObserver;
use App\Observers\ProductSearchObserver;
use App\Observers\SellerStoreWiseObserver;
use App\Observers\StoreObserver;
use App\Observers\UserObserver;
use App\Repositories\ProductInventoryManageRepository;
use App\Services\AssistantMcp\DeveloperNoteTool;
use App\Services\AssistantMcp\WriteTool;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // FIX: bind() 2 arg alır (abstract, concrete). 3. arg hatalıydı.
        $this->app->bind(InventoryManageInterface::class, ProductInventoryManageRepository::class);
        $this->app->tag(DeveloperNoteTool::class, WriteTool::class);

        // Eğer DynamicFieldOptionInterface için bir repo/provider varsa burada ayrıca bind et.
        // Örnek:
        // $this->app->bind(DynamicFieldOptionInterface::class, DynamicFieldOptionRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Load global constants (DEFAULT_LANGUAGE, etc.)
        require_once config_path('constants.php');

        // Observers
        User::observe(UserObserver::class);
        Customer::observe(CustomerObserver::class);
        Store::observe(SellerStoreWiseObserver::class);
        Store::observe(StoreObserver::class);
        Order::observe(OrderObserver::class);
        Product::observe(PublicCatalogCacheObserver::class);
        Product::observe(ProductSearchObserver::class);
        ProductBrand::observe(PublicCatalogCacheObserver::class);
        ProductCategory::observe(PublicCatalogCacheObserver::class);
        ProductVariant::observe(PublicCatalogCacheObserver::class);
        Store::observe(PublicCatalogCacheObserver::class);
        Slider::observe(PublicCatalogCacheObserver::class);
        Banner::observe(PublicCatalogCacheObserver::class);
        FlashSale::observe(PublicCatalogCacheObserver::class);
        FlashSaleProduct::observe(PublicCatalogCacheObserver::class);
        Blog::observe(PublicCatalogCacheObserver::class);

        // Morph map
        Relation::morphMap([
            'customer'    => Customer::class,
            'admin'       => User::class,
            'deliveryman' => User::class,
            'store'       => Store::class,
        ]);

        // Defaults (never crash)
        $timezone = 'UTC';
        $globalCurrency = 'USD';

        if (file_exists(storage_path('installed'))) {
            $timezone = (string) (com_option_get('com_site_time_zone') ?? 'UTC');
            $globalCurrency = com_option_get('com_site_global_currency', config('app.default_currency'));
        }

        // Normalize common alias/typo
        if ($timezone === 'Africa/Asmera') {
            $timezone = 'Africa/Asmara';
        }

        // Validate timezone; NEVER crash artisan/app
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = (string) (config('app.timezone') ?: 'UTC');
            if (!in_array($timezone, timezone_identifiers_list(), true)) {
                $timezone = 'UTC';
            }
        }

        config(['app.timezone' => $timezone]);
        date_default_timezone_set($timezone);

        config(['app.default_currency' => $globalCurrency]);
    }
}
