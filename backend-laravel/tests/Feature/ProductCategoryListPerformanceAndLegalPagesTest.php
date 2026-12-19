<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\FrontendController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductCategoryListPerformanceAndLegalPagesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_banner_colors_do_not_trigger_media_lookups(): void
    {
        $category = new \App\Models\ProductCategory();
        $category->setRelation('translations', collect());
        $category->setRelation('childrenRecursive', collect());
        $resource = new \App\Http\Resources\ProductChildCategoryResource($category);
        $request = Request::create('/api/v1/product-category/list', 'GET');
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        foreach ([null, '', '#fff', '#aabbcc', 'https://example.test/a.jpg', 'http://example.test/b.jpg'] as $value) {
            $category->category_banner = $value;
            $expected = empty($value) ? null : (str_starts_with($value, '#') ? '' : $value);
            $this->assertSame($expected, $resource->resolve($request)['category_banner_url']);
        }
        $this->assertSame(0, $queries);
        $category->category_banner = '999999992';
        $resource->resolve($request);
        $this->assertSame(1, $queries);
    }

    public function test_nested_media_and_translations_are_resolved_before_caching(): void
    {
        $prefix = uniqid('nested-', true);
        $insert = static function (string $suffix, ?int $parentId) use ($prefix): int {
            return DB::table('product_category')->insertGetId([
                'category_name' => $prefix . $suffix,
                'category_slug' => $prefix . $suffix,
                'type' => 'physical',
                'status' => 1,
                'parent_id' => $parentId,
                'category_thumb' => '999999991',
                'category_banner' => $suffix === 'root' ? '999999992' : '#fff',
            ]);
        };
        $parent = $insert('parent', null);
        $root = $insert('root', $parent);
        $branch = $insert('branch', $root);
        for ($i = 0; $i < 10; $i++) {
            $insert("leaf-$i", $branch);
        }
        DB::table('translations')->insert([
            'translatable_type' => \App\Models\ProductCategory::class,
            'translatable_id' => $branch,
            'language' => 'tr',
            'key' => 'category_name',
            'value' => 'Translated branch',
        ]);

        $request = Request::create('/api/v1/product-category/list', 'GET', [
            'language' => 'tr', 'parent_id' => $parent, '_test' => $prefix,
        ]);
        $controller = app(FrontendController::class);
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $cold = $controller->productCategoryList($request);
        $this->assertSame(200, $cold->getStatusCode());
        $this->assertSame('MISS', $cold->headers->get('X-Category-Cache'));
        $this->assertLessThanOrEqual(12, $queries);
        $child = $cold->getData(true)['data'][0]['children'][0];
        $this->assertSame('Translated branch', $child['label']);
        $this->assertCount(10, $child['children']);
        $this->assertSame('#fff', $child['category_banner']);
        $this->assertSame('', $child['category_banner_url']);
        $this->assertSame('', $child['children'][0]['category_banner_url']);
        $this->assertSame([], com_attachment_preload_store());

        $queries = 0;
        $warm = $controller->productCategoryList($request);
        $this->assertSame('HIT', $warm->headers->get('X-Category-Cache'));
        $this->assertSame($cold->getContent(), $warm->getContent());
        $this->assertSame(0, $queries);
    }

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
        Cache::forget('public_product_category_list:v2:' . $cacheVersion . ':' . md5(json_encode($request->query())));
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
        Cache::forget('public_product_category_list:v2:' . $cacheVersion . ':' . md5(json_encode($request->query())));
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
