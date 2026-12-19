<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\FrontendController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductCategoryListPerformanceAndLegalPagesTest extends TestCase
{
    public function test_product_category_list_avoids_n_plus_one_queries_on_cold_cache(): void
    {
        $cacheBuster = 'perf-test-' . uniqid('', true);
        $request = Request::create('/api/v1/product-category/list', 'GET', [
            'language' => 'tr',
            'per_page' => 100,
            '_test' => $cacheBuster,
        ]);

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $controller = app(FrontendController::class);
        $response = $controller->productCategoryList($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('MISS', $response->headers->get('X-Category-Cache'));

        $payload = $response->getData(true);
        $this->assertArrayHasKey('data', $payload);
        $this->assertArrayHasKey('meta', $payload);
        $this->assertLessThanOrEqual(
            12,
            $queries,
            "productCategoryList executed {$queries} SQL queries on cold cache (expected <= 12)."
        );

        $cacheVersion = Cache::get('public-catalog:version', '1');
        Cache::forget('public_product_category_list:' . $cacheVersion . ':' . md5(json_encode($request->query())));
    }

    public function test_product_category_list_flat_mode_avoids_n_plus_one_queries(): void
    {
        $cacheBuster = 'perf-flat-' . uniqid('', true);
        $request = Request::create('/api/v1/product-category/list', 'GET', [
            'language' => 'tr',
            'all' => 'true',
            'per_page' => 200,
            '_test' => $cacheBuster,
        ]);

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $controller = app(FrontendController::class);
        $response = $controller->productCategoryList($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertLessThanOrEqual(
            10,
            $queries,
            "productCategoryList(all=true) executed {$queries} SQL queries on cold cache (expected <= 10)."
        );

        $cacheVersion = Cache::get('public-catalog:version', '1');
        Cache::forget('public_product_category_list:' . $cacheVersion . ':' . md5(json_encode($request->query())));
    }

    public function test_ensure_legal_cms_pages_migration_exposes_all_four_slugs(): void
    {
        $migration = require database_path('migrations/2026_12_19_180000_ensure_legal_cms_pages_exist.php');
        $migration->up();

        $controller = app(FrontendController::class);
        foreach (['cerez-politikasi', 'on-bilgilendirme-formu', 'satici-sozlesmesi', 'mesafeli-satis-sozlesmesi'] as $slug) {
            $request = Request::create("/api/v1/pages/{$slug}", 'GET', ['language' => 'tr']);
            $response = $controller->page($request, $slug);
            $this->assertSame(200, $response->getStatusCode(), "Expected HTTP 200 for legal CMS page {$slug}");
            $payload = $response->getData(true);
            $this->assertNotEmpty($payload['content'] ?? null, "Expected non-empty content for {$slug}");
        }
    }
}
