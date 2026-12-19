<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\StoreType as StoreTypeEnum;
use Illuminate\Http\JsonResponse;
use App\Enums\Behaviour;
use App\Http\Resources\Banner\BannerPublicResource;
use App\Http\Resources\Com\AboutUsPublicResource;
use App\Http\Resources\Com\BecomeSellerPublicResource;
use App\Http\Resources\Com\ComAreaListForDropdownResource;
use App\Http\Resources\Com\ContactUsPublicResource;
use App\Http\Resources\Com\Department\DepartmentListForDropdown;
use App\Http\Resources\Com\Pagination\PaginationResource;
use App\Http\Resources\Com\PrivacyPolicyResource;
use App\Http\Resources\Com\Product\ProductAttributeResource;
use App\Http\Resources\Com\Product\ProductBrandPublicResource;
use App\Http\Resources\Com\Product\ProductCategoryPublicResource;
use App\Http\Resources\Com\Product\ProductCategoryResource;
use App\Http\Resources\Com\Product\ProductUnitPublicResource;
use App\Http\Resources\Com\Store\BehaviourPublicResource;
use App\Http\Resources\Com\Store\StorePublicDropdownResource;
use App\Http\Resources\Com\Store\StorePublicListResource;
use App\Http\Resources\Com\Store\StoreTypeDropdownPublicResource;
use App\Http\Resources\Coupon\CouponPublicResource;
use App\Http\Resources\Customer\CustomerPublicResource;
use App\Http\Resources\Order\OrderRefundReasonResource;
use App\Http\Resources\Product\FlashSaleAllProductPublicResource;
use App\Http\Resources\Product\FlashSaleWithProductPublicResource;
use App\Http\Resources\Product\NewArrivalPublicResource;
use App\Http\Resources\Product\ProductDetailsPublicResource;
use App\Http\Resources\Product\ProductKeywordSuggestionPublicResource;
use App\Http\Resources\Product\ProductPublicResource;
use App\Http\Resources\Product\ProductSuggestionPublicResource;
use App\Http\Resources\Product\RelatedProductPublicResource;
use App\Http\Resources\Product\StoreWiseProductDropdownResource;
use App\Http\Resources\Product\TopDealsPublicResource;
use App\Http\Resources\Product\TopRatedProductPublicResource;
use App\Http\Resources\Product\TrendingProductPublicResource;
use App\Http\Resources\Product\WeekBestProductPublicResource;
use App\Http\Resources\Seller\Store\StoreDetailsPublicResource;
use App\Http\Resources\Slider\SliderPublicResource;
use App\Http\Resources\Tag\TagPublicResource;
use App\Http\Resources\User\PageListResource;
use App\Interfaces\BannerInterface;
use App\Interfaces\OrderRefundInterface;
use App\Interfaces\ProductManageInterface;
use App\Models\Banner;
use App\Models\CouponLine;
use App\Services\AbandonedCartRecoveryOffer;
use App\Models\Customer;
use App\Models\Department;
use App\Models\FlashSaleProduct;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductBrand;
use App\Models\ProductCategory;
use App\Models\ProductSlugRedirect;
use App\Models\ProductView;
use App\Models\Review;
use App\Models\Slider;
use App\Models\Store;
use App\Models\StoreArea;
use App\Models\StoreType;
use App\Models\ShippingCampaign;
use App\Models\SystemCommission;
use App\Models\Tag;
use App\Models\Translation;
use App\Models\Unit;
use App\Services\FlashSaleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Calculation\Category;

class FrontendController extends Controller
{
    private const CASH_ON_DELIVERY_ALLOWED_STORE_TYPES = [
        StoreTypeEnum::RESTAURANT->value,
        StoreTypeEnum::CAFE->value,
        StoreTypeEnum::FAST_FOOD->value,
    ];
    public function __construct(
        protected BannerInterface        $bannerRepo,
        protected ProductManageInterface $productRepo,
        protected FlashSaleService       $flashSaleService,
        protected OrderRefundInterface   $orderRefundRepo
    )
    {

    }

    private function applyPublicCatalogScope($query)
    {
        return $query->publiclySellable();
    }

    private function applySellableVariantScope($query)
    {
        return $query->publiclySellable();
    }

    /**
     * Expand selected categories to every active descendant, regardless of
     * depth. The old implementation only included one level of children and
     * only when the selected category was a root. That silently dropped
     * products from nested category pages and filters.
     */
    private function expandCategoryIds(array $categoryIds): array
    {
        $requestedIds = array_values(array_unique(array_filter(
            array_map('intval', $categoryIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($requestedIds === []) {
            return [];
        }

        $categories = ProductCategory::query()
            ->where('status', 1)
            ->get(['id', 'parent_id']);
        $childrenByParent = [];

        foreach ($categories as $category) {
            if ($category->parent_id !== null) {
                $childrenByParent[(int) $category->parent_id][] = (int) $category->id;
            }
        }

        $expanded = [];
        $stack = $requestedIds;
        while ($stack !== []) {
            $categoryId = array_pop($stack);
            if (isset($expanded[$categoryId])) {
                continue;
            }

            $expanded[$categoryId] = true;
            foreach ($childrenByParent[$categoryId] ?? [] as $childId) {
                $stack[] = $childId;
            }
        }

        return array_keys($expanded);
    }

    /**
     * Lightweight, unpaginated product source for the XML sitemap.
     *
     * The regular product-list endpoint caps per_page at 100 and serializes the
     * full product resource. Using it for the sitemap silently exposed only the
     * first 100 of 10k+ sellable products and made pagination prohibitively
     * expensive. Keep this endpoint deliberately small and cacheable.
     */
    /**
     * GET /api/v1/sitemap/gone-products
     *
     * Katalogdan KALICI olarak kaldirilmis (soft-delete) urunlerin slug'lari.
     * Frontend middleware bunlari 404 yerine **410 Gone** ile yanitlar; 410
     * "bu kaynak kalici olarak yok" demektir ve Google indeksten 404'e gore
     * daha hizli duserur.
     *
     * Sadece slug listesi doner (2026-07: ~513 kayit, birkac on KB) ve 1 saat
     * cache'lenir; middleware her istekte DB'ye gitmez.
     */
    public function sitemapGoneProducts(): JsonResponse
    {
        $slugs = Cache::remember('seo:sitemap:gone-products:v3', now()->addHour(), function () {
            // Bu liste "bu slug kalici olarak yok" demek icin var; magazanin
            // abonelik durumuyla ilgisi yok. Varsayilan global scope, magazasi
            // da silinmis urunleri (Floky, Swan Uniform gibi) listeden
            // dusuruyordu ve o sayfalar 410 yerine 404 doruyordu — 364 slug.
            return Product::withoutGlobalScopes()
                ->onlyTrashed()
                ->whereNotNull('slug')
                ->where('slug', '!=', '')
                // A slug can belong to an old deleted row and later become a
                // canonical redirect for a living product. Redirect must win;
                // otherwise the Next middleware incorrectly returns 410.
                ->whereNotIn('slug', ProductSlugRedirect::query()->select('old_slug'))
                ->orderBy('id')
                ->pluck('slug')
                ->unique()
                ->values()
                ->all();
        });

        return response()->json(['data' => $slugs, 'count' => count($slugs)]);
    }

    public function sitemapProducts()
    {
        $items = Cache::remember('seo:sitemap:products:v1', now()->addHour(), function () {
            return Product::query()
                ->publiclySellable()
                ->select(['products.id', 'products.slug', 'products.updated_at'])
                ->with(['translations' => function ($query) {
                    $query->select([
                        'id',
                        'translatable_type',
                        'translatable_id',
                        'language',
                        'key',
                        'value',
                    ])
                        ->where('language', 'en')
                        ->where('key', 'name')
                        ->whereNotNull('value')
                        ->where('value', '!=', '');
                }])
                ->orderBy('products.id')
                ->get()
                ->map(static function (Product $product) {
                    $hasEnglishTranslation = $product->translations->isNotEmpty();

                    return [
                        'slug' => $product->slug,
                        'updated_at' => optional($product->updated_at)->toIso8601String(),
                        // Scraper imports are Turkish by default. Publishing an
                        // identical /en duplicate without a real translation
                        // wastes crawl budget and creates duplicate canonicals.
                        'locales' => $hasEnglishTranslation ? ['tr', 'en'] : ['tr'],
                    ];
                })
                ->values();
        });

        return response()->json([
            'data' => $items,
            'meta' => ['total' => $items->count()],
        ]);
    }

    public function departments()
    {
        $departments = Department::where('status', 1)->get();
        if ($departments->isNotEmpty()) {
            return response()->json([
                    'status' => true,
                    'status_code' => 200,
                    'data' => DepartmentListForDropdown::collection($departments)
                ]
            );
        } else {
            return response()->json([
                'status' => false,
                'status_code' => 404,
                'message' => __('messages.data_not_found')
            ]);
        }
    }

    public function stores(Request $request)
    {
        if (auth('api')->check()) {
            $query = Store::query();
        } else {
            $query = Store::validForCustomerView();
        }

        // Apply store type filter if provided
        if ($request->filled('store_type')) {
            $query->where('store_type', $request->store_type);
        }

        // Apply featured stores filter if provided
        if ($request->filled('is_featured')) {
            $query->where('is_featured', $request->is_featured);
        }
        // Order by rating if top_rated requested
        if ($request->filled('top_rated') && $request->top_rated) {
            // Join rating subquery
            $query->addSelect([
                'rating' => Review::selectRaw('ROUND(AVG(rating), 2)')
                    ->whereColumn('store_id', 'stores.id')
                    ->where('reviewable_type', Product::class)
                    ->where('status', 'approved')
            ])->orderByDesc('rating');
            $query->having('rating', '>=', 2);
        }
        // Limit
        if ($request->filled('limit')) {
            $stores = $query
                ->with(['area', 'seller', 'related_translations', 'products'])
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->limit($request->limit)
                ->get();

            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.data_found'),
                'data' => StorePublicListResource::collection($stores),
                'meta' => null
            ]);
        }
        // Pagination
        $perPage = max(1, min(100, (int) $request->get('per_page', 10)));
        $stores = $query
            ->with(['area', 'seller', 'related_translations', 'products'])
            ->where('status', 1)
            ->where('deleted_at', null)
            ->paginate($perPage);

        return response()->json([
            'status' => true,
            'status_code' => 200,
            'message' => __('messages.data_found'),
            'data' => StorePublicListResource::collection($stores),
            'meta' => new PaginationResource($stores)
        ]);
    }

    public function storesDropdown(Request $request)
    {
        if (auth('api')->check()) {
            $query = Store::where('status', 1)
                ->whereNull('deleted_at');
        } else {
            $query = Store::validForCustomerView()->where('status', 1)
                ->whereNull('deleted_at');
        }

        if ($request->has('store_type') && !empty($request->store_type)) {
            $query->where('store_type', $request->store_type);
        }
        if ($request->has('search') && !empty($request->search)) {
            $query->where('name', 'LIKE', '%' . $request->search . '%');
        }
        $stores = $query->paginate(500);
        if ($stores->isNotEmpty()) {
            return response()->json([
                'message' => __('messages.data_found'),
                'data' => StorePublicDropdownResource::collection($stores),
                'meta' => new PaginationResource($stores)
            ], 200);
        }
        return response()->json([
            'message' => __('messages.data_not_found'),
        ], 404);
    }

    public function storeDetails(Request $request)
    {
        if (auth('api')->check()) {
            $query = Store::query();
        } else {
            $query = Store::validForCustomerView();
        }

        // StoreDetailsPublicResource loads only the small, explicitly limited
        // product collections it needs. Eager-loading products.variants here
        // fetched the complete catalogue before the resource applied take(20),
        // making large seller pages slow and memory-heavy.
        $store = $query->with(['area', 'seller', 'related_translations'])
            ->where('slug', $request->slug)->first();
        if (!$store && empty($store)) {
            return response()->json([
                'message' => __('messages.data_not_found')
            ], 404);
        }
        return response()->json([
            'status' => true,
            'status_code' => 200,
            'message' => __('messages.data_found'),
            'data' => new StoreDetailsPublicResource($store),
        ]);
    }

    public function keywordSuggestions(Request $request)
    {
        // Validate the query input
        $query = $request->input('query');
        if (!$query) {
            return response()->json([
                'message' => 'Query parameter is required.',
            ], 422);
        }

        $maxSuggestions = 10; // Limit the number of suggestions

        // Search dynamically based on product title or description
        $keywordSuggestions = $this->applyPublicCatalogScope(Product::query())
            ->where(function ($productQuery) use ($query) {
                $productQuery->where('name', 'like', "{$query}%")
                    ->orWhere('description', 'like', "{$query}%");
            })
            ->distinct() // Avoid duplicate suggestions
            ->limit($maxSuggestions) // Limit results
            ->get();

        return response()->json([
            'success' => true,
            'data' => ProductKeywordSuggestionPublicResource::collection($keywordSuggestions),
        ]);
    }

    public function searchSuggestions(Request $request)
    {
        // Validate the query input
        $query = $request->input('query');
        if (!$query) {
            return response()->json([
                'message' => 'Query parameter is required.',
            ], 200);
        }
        $productSuggestions = $this->applyPublicCatalogScope(Product::query())
            ->where(function ($productQuery) use ($query) {
                $productQuery->where('name', 'like', "%{$query}%")
                    ->orWhere('description', 'like', "%{$query}%")
                    ->orWhereHas('tags', function ($tagQuery) use ($query) {
                        $tagQuery->where('name', 'like', "%{$query}%");
                    })
                    ->orWhereHas('variants', function ($variantQuery) use ($query) {
                        $variantQuery->where('sku', 'like', "%{$query}%")
                            ->orWhere('attributes', 'like', "%{$query}%");
                    });
            })
            ->with([
                'variants' => fn ($query) => $this->applySellableVariantScope($query)
                    ->select('id', 'product_id', 'sku', 'price', 'stock_quantity', 'special_price'),
                'store',
                'category',
            ])
            ->get();
        return response()->json([
            'data' => ProductSuggestionPublicResource::collection($productSuggestions),
        ], 200);
    }

    /**
     * Urun listesi sorgusuna arama filtresi + alaka sirasi uygular.
     *
     * Eski davranis tek LIKE '%tum sorgu%' idi: "koşu bandı 3 hp" gibi aramalar,
     * kelimeler urun adinda birebir ayni sirada bitisik gecmedigi icin 0 sonuc
     * doruyordu. Ayrica hic alaka sirasi yoktu — "protein" aramasinda adinda
     * protein gecmeyen, sadece aciklamasinda gecen urunler basa gelebiliyordu.
     *
     * Yeni davranis: her kelime AND'lenir (kelime basina ad VEYA aciklama),
     * sonuclar "adi sorguyla basliyor > adinda kelime basinda geciyor >
     * adinda geciyor > sadece aciklamada geciyor" sirasina gore siralanir.
     * Kullanici acik bir sort sectiyse (fiyat/yeni) o birincil kalir.
     */
    private function applyRelevanceSearch($query, $rawTerm): void
    {
        $normalizer = app(\App\Services\SearchNormalizer::class);
        $term = $normalizer->normalize((string) $rawTerm);
        if ($term === '') {
            return;
        }

        $tokens = $normalizer->expandedTokens($term);
        if (empty($tokens)) {
            $tokens = [[$term]];
        }

        $query->where(function ($outer) use ($tokens) {
            foreach ($tokens as $alternatives) {
                $outer->where(function ($q) use ($alternatives) {
                    foreach ($alternatives as $alternative) {
                        $q->orWhere('products.search_text', 'like', '%' . $alternative . '%');
                    }
                });
            }
        });

        $query->orderByRaw(
            'CASE WHEN products.search_text LIKE ? THEN 0 WHEN products.search_text LIKE ? THEN 1 WHEN products.search_text LIKE ? THEN 2 ELSE 3 END',
            [$term . '%', '% ' . $term . '%', '%' . $term . '%']
        );
    }

    public function popularProducts(Request $request)
    {
        if (isset($request->id)) {
            $product = $this->applyPublicCatalogScope(
                Product::with([
                    'variants' => fn ($query) => $this->applySellableVariantScope($query),
                    'store',
                    'related_translations',
                ])
            )
                ->findOrFail($request->id);

            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.data_found'),
                'data' => new ProductDetailsPublicResource($product),
                'related_products' => RelatedProductPublicResource::collection(
                    $product->relatedProductsWithCategoryFallback()
                )
            ]);
        }

        $query = $this->applyPublicCatalogScope(Product::query());
        // Location wise product filter
        $userLat = $request->user_lat;
        $userLng = $request->user_lng;
        $useLocationFilter = false;

        if ($userLat && $userLng) {
            $radius = $request->radius ?? 10;

            // Clone the base query to apply location filter
            $locationQuery = clone $query;

            $locationQuery->join('stores', 'stores.id', '=', 'products.store_id')
                ->select('products.*')
                ->selectRaw('
            (6371 * acos(
                cos(radians(?)) *
                cos(radians(stores.latitude)) *
                cos(radians(stores.longitude) - radians(?)) +
                sin(radians(?)) *
                sin(radians(stores.latitude))
            )) AS distance
        ', [$userLat, $userLng, $userLat])
                ->having('distance', '<', $radius)
                ->orderBy('distance');

            // Test if location-filtered query returns any product
            $testResults = (clone $locationQuery)->take(1)->get();

            if ($testResults->isNotEmpty()) {
                $query = $locationQuery;
                $useLocationFilter = true;
            }
        }

        // Category filter (including descendants at every depth)
        if (!empty($request->category_id) && is_array($request->category_id)) {
            $allCategoryIds = $this->expandCategoryIds($request->category_id);

            if (!empty($allCategoryIds)) {
                $query->whereIn('category_id', $allCategoryIds);
            }
        }

        // Brand filter
        if (!empty($request->brand_id) && is_array($request->brand_id)) {
            $query->whereIn('brand_id', $request->brand_id);
        }
        // Price range filter
        if (isset($request->min_price) && isset($request->max_price)) {
            $query->whereHas('variants', function ($q) use ($request) {
                $q->whereBetween('price', [$request->min_price, $request->max_price]);
            });
        }
        // Availability filter
        if (isset($request->availability)) {
            $query->whereHas('variants', fn($q) => $q->where('stock_quantity', $request->availability ? '>' : '=', 0)
            );
        }
        // Type filter
        if (!empty($request->type)) {
            if (is_array($request->type)) {
                $query->whereIn('type', $request->type);
            } else {
                $query->where('type', $request->type);
            }
        }
        // Minimum rating filter
        if (isset($request->min_rating)) {
            $avgRatingSub = DB::table('reviews')
                ->select('reviewable_id', DB::raw('AVG(rating) as average_rating'))
                ->where('reviewable_type', Product::class)
                ->where('status', 'approved')
                ->groupBy('reviewable_id');

            $query->joinSub($avgRatingSub, 'product_ratings', function ($join) {
                $join->on('products.id', '=', 'product_ratings.reviewable_id');
            })->where('product_ratings.average_rating', '>=', $request->min_rating);
        }

        if (isset($request->sort)) {
            switch ($request->sort) {
                case 'price_low_high':
                case 'price_high_low':
                    $aggregateFunction = $request->sort === 'price_low_high' ? 'MIN' : 'MAX';

                    $query->addSelect([
                        'effective_price' => \DB::table('product_variants')
                            ->selectRaw("{$aggregateFunction}(CASE 
                        WHEN special_price IS NOT NULL AND special_price > 0 AND special_price < price 
                            THEN special_price 
                        ELSE price 
                    END)")
                            ->whereColumn('product_variants.product_id', 'products.id')
                    ])->orderBy('effective_price', $request->sort === 'price_low_high' ? 'asc' : 'desc');
                    break;

                case 'newest':
                    $query->orderBy('products.created_at', 'desc');
                    break;

                default:
                    $query->latest('products.created_at');
            }
        }

        // Arama: cok kelimeli AND + alaka sirasi (detay: applyRelevanceSearch)
        $this->applyRelevanceSearch($query, $request->search);

        // Featured products
        if (isset($request->is_featured) && $request->is_featured) {
            $query->where('is_featured', true);
        }

        // Base filters
        // Order by most viewed
        $query->orderByDesc('products.is_hero')->orderByDesc('views');

        // Pagination
        $perPage = max(1, min(100, (int) ($request->per_page ?? 10)));

        $products = $query->with([
            'category', 'unit', 'tags', 'store', 'brand', 'related_translations',
            'variants' => function ($query) use ($request) {
                $this->applySellableVariantScope($query);
                $query->select('*')
                    ->addSelect(DB::raw('
            CASE 
                WHEN special_price IS NOT NULL AND special_price > 0 AND special_price < price 
                    THEN special_price 
                ELSE price 
            END as effective_price
        '));

                if ($request->sort === "price_low_high") {
                    $query->orderBy('effective_price', 'asc')->limit(1);
                } elseif ($request->sort === "price_high_low") {
                    $query->orderBy('effective_price', 'desc')->limit(1);
                }
            }
        ])->paginate($perPage);

        $uniqueAttributes = $this->getUniqueAttributesFromVariants($products);

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => ProductPublicResource::collection($products),
            'meta' => new PaginationResource($products),
            'filters' => $uniqueAttributes,
            'locationFilter' => $useLocationFilter
        ], 200);
    }


    public function topDeals(Request $request)
    {
        $query = $this->applyPublicCatalogScope(Product::query());
        // Apply filters
        if ($request->filled('id')) {
            $product = $query
                ->with([
                    'variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                    'store',
                ])
                ->findOrFail($request->id);

            return response()->json([
                'message' => __('messages.data_found'),
                'data' => new ProductDetailsPublicResource($product),
                'related_products' => RelatedProductPublicResource::collection($product->relatedProductsWithCategoryFallback())
            ], 200);
        }
        $query->select('products.id', 'products.name', 'products.slug', 'products.store_id', 'products.category_id', 'products.image', 'products.description') // Specify only necessary columns
        ->selectRaw('MAX((product_variants.price - product_variants.special_price) / product_variants.price) AS max_discount_percentage')
            ->join('product_variants', 'products.id', '=', 'product_variants.product_id')
            ->whereNotNull('product_variants.special_price')
            ->whereColumn('product_variants.special_price', '<', 'product_variants.price')
            ->whereNull('product_variants.deleted_at')
            ->whereNull('products.deleted_at')
            ->groupBy('products.id', 'products.name', 'products.slug', 'products.store_id', 'products.category_id', 'products.image', 'products.description');

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled(['min_price', 'max_price'])) {
            $query->whereHas('variants', function ($q) use ($request) {
                $q->whereBetween('price', [$request->min_price, $request->max_price]);
            });
        }

        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }

        if ($request->filled('availability')) {
            $availability = $request->availability;
            $query->whereHas('variants', function ($q) use ($availability) {
                $q->where('stock_quantity', $availability ? '>' : '=', 0);
            });
        }

        // Apply sorting
        if ($request->filled('sort')) {
            switch ($request->sort) {
                case 'price_low_high':
                    $query->orderByHas('variants', fn($q) => $q->orderBy('price', 'asc'));
                    break;

                case 'price_high_low':
                    $query->orderByHas('variants', fn($q) => $q->orderBy('price', 'desc'));
                    break;

                case 'newest':
                    $query->orderBy('created_at', 'desc');
                    break;

                default:
                    $query->latest();
            }
        }

        // Apply date filter
        if ($request->filled('date_filter')) {
            switch ($request->date_filter) {
                case 'today':
                    $query->whereDate('created_at', today());
                    break;

                case 'last_week':
                    $query->whereBetween('created_at', [now()->startOfWeek(), now()->endOfWeek()]);
                    break;

                case 'last_month':
                    $query->whereBetween('created_at', [now()->subMonth()->startOfMonth(), now()->subMonth()->endOfMonth()]);
                    break;

                default:
                    $query->latest();
            }
        }

        // Pagination
        $perPage = max(1, min(100, (int) $request->get('per_page', 10)));
        $products = $query
            ->with([
                'store',
                'brand',
                'variants' => function ($q) {
                    $this->applySellableVariantScope($q);
                    $q->select(
                        'id',
                        'stock_quantity',
                        'product_id',
                        'special_price',
                        'price',
                        'variant_slug',
                        'sku',
                        'pack_quantity',
                        'weight_major',
                        'weight_gross',
                        'weight_net',
                        'attributes',
                        'unit_id',
                        'length',
                        'width',
                        'height',
                        'image',
                        'order_count',
                        'status',
                        DB::raw('ROUND(((price - special_price) / price) * 100, 2) as discount_percentage')
                    )
                        ->whereNotNull('special_price')
                        ->whereColumn('special_price', '<', 'price')
                        ->orderByRaw('discount_percentage DESC');
                },
                'related_translations',
            ])
            ->orderBy('max_discount_percentage', 'desc')
            ->paginate($perPage);

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => TopDealsPublicResource::collection($products),
            'meta' => new PaginationResource($products)
        ], 200);

    }

    public function bestSellingProducts(Request $request)
    {
        // If product ID is passed, return a single product with details
        if (isset($request->id)) {
            $product = $this->applyPublicCatalogScope(
                Product::with([
                    'variants' => fn ($query) => $this->applySellableVariantScope($query),
                    'store',
                    'related_translations',
                ])
            )
                ->findOrFail($request->id);

            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.data_found'),
                'data' => new ProductDetailsPublicResource($product),
                'related_products' => RelatedProductPublicResource::collection(
                    $product->relatedProductsWithCategoryFallback()
                )
            ]);
        }

        $query = $this->applyPublicCatalogScope(Product::query());
        // Location wise product filter
        $userLat = $request->user_lat;
        $userLng = $request->user_lng;
        $useLocationFilter = false;

        if ($userLat && $userLng) {
            $radius = $request->radius ?? 10;

            // Clone the base query to apply location filter
            $locationQuery = clone $query;

            $locationQuery->join('stores', 'stores.id', '=', 'products.store_id')
                ->select('products.*')
                ->selectRaw('
            (6371 * acos(
                cos(radians(?)) *
                cos(radians(stores.latitude)) *
                cos(radians(stores.longitude) - radians(?)) +
                sin(radians(?)) *
                sin(radians(stores.latitude))
            )) AS distance
        ', [$userLat, $userLng, $userLat])
                ->having('distance', '<', $radius)
                ->orderBy('distance');

            // Test if location-filtered query returns any product
            $testResults = (clone $locationQuery)->take(1)->get();

            if ($testResults->isNotEmpty()) {
                $query = $locationQuery;
                $useLocationFilter = true;
            }
        }

        // Category filter (including descendants at every depth)
        if (!empty($request->category_id) && is_array($request->category_id)) {
            $allCategoryIds = $this->expandCategoryIds($request->category_id);

            if (!empty($allCategoryIds)) {
                $query->whereIn('category_id', $allCategoryIds);
            }
        }

        // Brand filter
        if (!empty($request->brand_id) && is_array($request->brand_id)) {
            $query->whereIn('brand_id', $request->brand_id);
        }

        // Price range filter
        if (isset($request->min_price) && isset($request->max_price)) {
            $query->whereHas('variants', function ($q) use ($request) {
                $q->whereBetween('price', [$request->min_price, $request->max_price]);
            });
        }

        // Availability filter
        if (isset($request->availability)) {
            $query->whereHas('variants', fn($q) => $q->where('stock_quantity', $request->availability ? '>' : '=', 0)
            );
        }

        // Type filter
        if (!empty($request->type)) {
            if (is_array($request->type)) {
                $query->whereIn('type', $request->type);
            } else {
                $query->where('type', $request->type);
            }
        }

        // Minimum rating filter
        if (isset($request->min_rating)) {
            $avgRatingSub = DB::table('reviews')
                ->select('reviewable_id', DB::raw('AVG(rating) as average_rating'))
                ->where('reviewable_type', Product::class)
                ->where('status', 'approved')
                ->groupBy('reviewable_id');

            $query->joinSub($avgRatingSub, 'product_ratings', function ($join) {
                $join->on('products.id', '=', 'product_ratings.reviewable_id');
            })->where('product_ratings.average_rating', '>=', $request->min_rating);
        }

        // Sorting logic
        if (isset($request->sort)) {
            switch ($request->sort) {
                case 'price_low_high':
                case 'price_high_low':
                    $aggregateFunction = $request->sort === 'price_low_high' ? 'MIN' : 'MAX';

                    $query->addSelect([
                        'effective_price' => \DB::table('product_variants')
                            ->selectRaw("{$aggregateFunction}(CASE 
                        WHEN special_price IS NOT NULL AND special_price > 0 AND special_price < price 
                            THEN special_price 
                        ELSE price 
                    END)")
                            ->whereColumn('product_variants.product_id', 'products.id')
                    ])->orderBy('effective_price', $request->sort === 'price_low_high' ? 'asc' : 'desc');
                    break;

                case 'newest':
                    $query->orderBy('products.created_at', 'desc');
                    break;

                default:
                    $query->latest('products.created_at');
            }
        }

        // Search filter
        if (!empty($request->search)) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                    ->orWhere('description', 'like', '%' . $request->search . '%');
            });
        }

        // Featured products
        if (isset($request->is_featured) && $request->is_featured) {
            $query->where('is_featured', true);
        }

        // Order by best-selling (order_count), then by views as secondary
        $query->orderByDesc('products.is_hero')->orderByDesc('order_count')->orderByDesc('views');

        // Pagination
        $perPage = max(1, min(100, (int) ($request->per_page ?? 10)));

        $products = $query->with([
            'category', 'unit', 'tags', 'store', 'brand', 'related_translations',
            'variants' => function ($query) use ($request) {
                $this->applySellableVariantScope($query);
                $query->select('*')
                    ->addSelect(DB::raw('
                CASE
                WHEN special_price IS NOT NULL AND special_price > 0 AND special_price < price 
                    THEN special_price 
                ELSE price 
            END as effective_price
        '));

                if ($request->sort === "price_low_high") {
                    $query->orderBy('effective_price', 'asc')->limit(1);
                } elseif ($request->sort === "price_high_low") {
                    $query->orderBy('effective_price', 'desc')->limit(1);
                }
            }
        ])->paginate($perPage);

        $uniqueAttributes = $this->getUniqueAttributesFromVariants($products);

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => ProductPublicResource::collection($products),
            'meta' => new PaginationResource($products),
            'filters' => $uniqueAttributes,
            'locationFilter' => $useLocationFilter
        ], 200);
    }

    public function featuredProducts(Request $request)
    {
        // If product ID is passed, return a single featured product with details
        if (isset($request->id)) {
            $product = $this->applyPublicCatalogScope(
                Product::with([
                    'variants' => fn ($query) => $this->applySellableVariantScope($query),
                    'store',
                    'related_translations',
                ])
            )
                ->where('is_featured', true)
                ->findOrFail($request->id);

            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.data_found'),
                'data' => new ProductDetailsPublicResource($product),
                'related_products' => RelatedProductPublicResource::collection(
                    $product->relatedProductsWithCategoryFallback()
                )
            ]);
        }

        $query = $this->applyPublicCatalogScope(Product::query());
        // Location wise product filter
        $userLat = $request->user_lat;
        $userLng = $request->user_lng;
        $useLocationFilter = false;

        if ($userLat && $userLng) {
            $radius = $request->radius ?? 10;

            // Clone the base query to apply location filter
            $locationQuery = clone $query;

            $locationQuery->join('stores', 'stores.id', '=', 'products.store_id')
                ->select('products.*')
                ->selectRaw('
            (6371 * acos(
                cos(radians(?)) *
                cos(radians(stores.latitude)) *
                cos(radians(stores.longitude) - radians(?)) +
                sin(radians(?)) *
                sin(radians(stores.latitude))
            )) AS distance
        ', [$userLat, $userLng, $userLat])
                ->having('distance', '<', $radius)
                ->orderBy('distance');

            // Test if location-filtered query returns any product
            $testResults = (clone $locationQuery)->take(1)->get();

            if ($testResults->isNotEmpty()) {
                $query = $locationQuery;
                $useLocationFilter = true;
            }
        }

        // Category filter (including descendants at every depth)
        if (!empty($request->category_id) && is_array($request->category_id)) {
            $allCategoryIds = $this->expandCategoryIds($request->category_id);

            if (!empty($allCategoryIds)) {
                $query->whereIn('category_id', $allCategoryIds);
            }
        }

        // Brand filter
        if (!empty($request->brand_id) && is_array($request->brand_id)) {
            $query->whereIn('brand_id', $request->brand_id);
        }

        // Price range filter
        if (isset($request->min_price) && isset($request->max_price)) {
            $query->whereHas('variants', function ($q) use ($request) {
                $q->whereBetween('price', [$request->min_price, $request->max_price]);
            });
        }

        // Availability filter
        if (isset($request->availability)) {
            $query->whereHas('variants', fn($q) => $q->where('stock_quantity', $request->availability ? '>' : '=', 0));
        }

        // Type filter
        if (!empty($request->type)) {
            if (is_array($request->type)) {
                $query->whereIn('type', $request->type);
            } else {
                $query->where('type', $request->type);
            }
        }

        // Minimum rating filter
        if (isset($request->min_rating)) {
            $avgRatingSub = DB::table('reviews')
                ->select('reviewable_id', DB::raw('AVG(rating) as average_rating'))
                ->where('reviewable_type', Product::class)
                ->where('status', 'approved')
                ->groupBy('reviewable_id');

            $query->joinSub($avgRatingSub, 'product_ratings', function ($join) {
                $join->on('products.id', '=', 'product_ratings.reviewable_id');
            })->where('product_ratings.average_rating', '>=', $request->min_rating);
        }

        // Search filter
        if (!empty($request->search)) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                    ->orWhere('description', 'like', '%' . $request->search . '%');
            });
        }

        // Sorting logic
        if (isset($request->sort)) {
            switch ($request->sort) {
                case 'price_low_high':
                case 'price_high_low':
                    $aggregateFunction = $request->sort === 'price_low_high' ? 'MIN' : 'MAX';

                    $query->addSelect([
                        'effective_price' => \DB::table('product_variants')
                            ->selectRaw("{$aggregateFunction}(CASE 
                        WHEN special_price IS NOT NULL AND special_price > 0 AND special_price < price 
                            THEN special_price 
                        ELSE price 
                    END)")
                            ->whereColumn('product_variants.product_id', 'products.id')
                    ])->orderBy('effective_price', $request->sort === 'price_low_high' ? 'asc' : 'desc');
                    break;

                case 'newest':
                    $query->orderBy('products.created_at', 'desc');
                    break;

                default:
                    $query->latest('products.created_at');
            }
        }

        $query->where('products.is_featured', true)
            ->whereNotNull('products.homepage_featured_rank');

        // Pagination
        $perPage = max(1, min(100, (int) ($request->per_page ?? 10)));

        $products = $query->reorder('products.homepage_featured_rank')->with([
            'category', 'unit', 'tags', 'store', 'brand', 'related_translations',
            'variants' => function ($query) use ($request) {
                $this->applySellableVariantScope($query);
                $query->select('*')
                    ->addSelect(DB::raw('
            CASE 
                WHEN special_price IS NOT NULL AND special_price > 0 AND special_price < price 
                    THEN special_price 
                ELSE price 
            END as effective_price
        '));

                if ($request->sort === "price_low_high") {
                    $query->orderBy('effective_price', 'asc')->limit(1);
                } elseif ($request->sort === "price_high_low") {
                    $query->orderBy('effective_price', 'desc')->limit(1);
                }
            }
        ])->paginate($perPage);

        $uniqueAttributes = $this->getUniqueAttributesFromVariants($products);

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => ProductPublicResource::collection($products),
            'meta' => new PaginationResource($products),
            'filters' => $uniqueAttributes,
            'locationFilter' => $useLocationFilter
        ]);
    }

    public function trendingProducts(Request $request)
    {
        $query = $this->applyPublicCatalogScope(Product::query());

        if (isset($request->id)) {
            $product = $query
                ->with([
                    'variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                    'store',
                ])
                ->findOrFail($request->id);

            return response()->json([
                'message' => __('messages.data_found'),
                'data' => new ProductDetailsPublicResource($product),
                'related_products' => RelatedProductPublicResource::collection($product->relatedProductsWithCategoryFallback())
            ]);
        }

        // Fetch trending products with scores
        $trendingProducts = $query
            ->withTrendingScore() // Use the trending score scope
            ->with([
                'variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                'store',
            ])
            ->orderByDesc('products.is_hero')
            ->orderByDesc('trending_score') // Sort by calculated trending score
            ->paginate(max(1, min(100, (int) ($request->per_page ?? 10))));

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => TrendingProductPublicResource::collection($trendingProducts),
            'meta' => new PaginationResource($trendingProducts)
        ]);

    }


    public function weekBestProducts(Request $request)
    {
        $query = $this->applyPublicCatalogScope(Product::query());

        if (isset($request->id)) {
            $product = $query
                ->with([
                    'variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                    'store',
                ])
                ->findOrFail($request->id);

            return response()->json([
                'message' => __('messages.data_found'),
                'data' => new ProductDetailsPublicResource($product),
                'related_products' => RelatedProductPublicResource::collection($product->relatedProductsWithCategoryFallback())
            ]);
        }
        // Filter products created or updated in the last week
        $lastWeek = now()->subWeek();
        // Fetch products with the highest order count or rating in the last week
        $weekBestProducts = $query
            ->with([
                'variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                'store',
                'category',
            ])
            ->where(function ($query) use ($lastWeek) {
                $query->where('created_at', '>=', $lastWeek)
                    ->orWhere('updated_at', '>=', $lastWeek);
            })
            ->orderByDesc('order_count')
            ->paginate(max(1, min(100, (int) ($request->per_page ?? 10))));

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => WeekBestProductPublicResource::collection($weekBestProducts),
            'meta' => new PaginationResource($weekBestProducts)
        ], 200);
    }

    public function flashDeals()
    {
        $flashSaleProducts = $this->flashSaleService->getValidFlashSales();
        return response()->json([
            'message' => __('messages.data_found'),
            'data' => FlashSaleWithProductPublicResource::collection($flashSaleProducts)
        ], 200);

    }

    public function getActiveShippingCampaigns()
    {
        $campaigns = ShippingCampaign::where('status', true)->get()->map(function ($c) {
            return [
                'id'               => $c->id,
                'title'            => $c->title,
                'description'      => $c->description,
                'image_url'        => $c->image_url,
                'background_color' => $c->background_color,
                'title_color'      => $c->title_color,
                'description_color'=> $c->description_color,
                'button_text'      => $c->button_text,
                'button_text_color'=> $c->button_text_color,
                'button_bg_color'  => $c->button_bg_color,
                'button_url'       => $c->button_url,
                'min_order_value'  => (float) $c->min_order_value,
            ];
        });

        // Fallback: if no active campaign, use SystemCommission settings
        $systemCommission = SystemCommission::first();
        $freeShippingMinOrderValue = $campaigns->isNotEmpty()
            ? (float) $campaigns->first()['min_order_value']
            : (float) ($systemCommission->free_shipping_min_order_value ?? 0);
        $minimumShippingCharge = (float) ($systemCommission->order_shipping_charge ?? 0);

        return response()->json([
            'data' => $campaigns,
            'free_shipping_min_order_value' => $freeShippingMinOrderValue,
            'minimum_shipping_charge' => $minimumShippingCharge,
        ]);
    }

    public function flashDealProducts(Request $request)
    {
        // If a specific flash deal product ID is requested
        if (isset($request->id)) {
            $flashDealProduct = FlashSaleProduct::with([
                'product.variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                'product.store', 'product.related_translations', 'flashSale.related_translations',
            ])
                ->whereHas('product', fn ($productQuery) => $this->applyPublicCatalogScope($productQuery))
                ->where('product_id', $request->product_id)->first();

            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.data_found'),
                'data' => new FlashSaleAllProductPublicResource($flashDealProduct)
            ]);
        }

        $query = FlashSaleProduct::query()->with([
            'product.category',
            'product.unit',
            'product.tags',
            'product.store',
            'product.brand',
            'product.related_translations',
            'product.variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
            'flashSale.related_translations'
        ])->whereHas('product', fn ($productQuery) => $this->applyPublicCatalogScope($productQuery))
        ->whereHas('flashSale', function ($query) {
            $query->where('status', 1);
        });

        // Location wise product filter
        $userLat = $request->user_lat;
        $userLng = $request->user_lng;
        $useLocationFilter = false;

        if ($userLat && $userLng) {
            $radius = $request->radius ?? 10;

            // Base query backup
            $baseQuery = clone $query;

            // Build location-aware flash sale product filter
            $locationQuery = $query
                ->join('products', 'products.id', '=', 'flash_sale_products.product_id')
                ->join('stores', 'stores.id', '=', 'products.store_id')
                ->select('flash_sale_products.*')
                ->selectRaw('
            (6371 * acos(
                cos(radians(?)) *
                cos(radians(stores.latitude)) *
                cos(radians(stores.longitude) - radians(?)) +
                sin(radians(?)) *
                sin(radians(stores.latitude))
            )) AS distance
        ', [$userLat, $userLng, $userLat])
                ->having('distance', '<', $radius)
                ->orderBy('distance');

            if ($locationQuery->take(1)->exists()) {
                $query = $locationQuery;
                $useLocationFilter = true;
            } else {
                $query = $baseQuery;
                $useLocationFilter = false;
            }
        }


        // Apply category filter (multiple categories)
        if (!empty($request->category_id) && is_array($request->category_id)) {
            $allCategoryIds = $this->expandCategoryIds($request->category_id);

            // Apply the category filter
            $query->whereHas('product', function ($q1) use ($allCategoryIds) {
                $q1->whereIn('category_id', $allCategoryIds);
            });
        }

        if (!empty($request->type)) {
            if (is_array($request->type)) {
                $query->whereHas('product', function ($q1) use ($request) {
                    $q1->whereIn('type', $request->type);
                });
            } else {
                $query->whereHas('product', function ($q1) use ($request) {
                    $q1->where('type', $request->type);
                });
            }
        }

        // Store filter
        if (!empty($request->store_id)) {
            $query->where('store_id', $request->store_id);
        }

        // Flash Sale ID filter
        if (filter_var($request->flash_sale_id, FILTER_VALIDATE_INT) && (int)$request->flash_sale_id !== 0) {
            $query->where('flash_sale_id', (int)$request->flash_sale_id);
        }

        // Status filter
        if (isset($request->status)) {
            $query->where('status', $request->status);
        }

        // Search by product name or SKU
        if (!empty($request->search)) {
            $query->whereHas('product', function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                    ->orWhere('sku', 'like', '%' . $request->search . '%');
            });
        }

        // Filter by minimum rating
        if (isset($request->min_rating)) {
            $avgRatingSub = DB::table('reviews')
                ->select('reviewable_id', DB::raw('AVG(rating) as average_rating'))
                ->where('reviewable_type', Product::class)
                ->where('status', 'approved')
                ->groupBy('reviewable_id');

            $query->whereHas('product', function ($q) use ($avgRatingSub, $request) {
                $q->joinSub($avgRatingSub, 'product_ratings', function ($join) {
                    $join->on('products.id', '=', 'product_ratings.reviewable_id');
                })->where('product_ratings.average_rating', '>=', $request->min_rating);
            });
        }

        // Sort options
        if (isset($request->sort)) {
            switch ($request->sort) {
                case 'price_low_high':
                case 'price_high_low':
                    $aggregateFunction = $request->sort === 'price_low_high' ? 'MIN' : 'MAX';

                    $query->addSelect([
                        'effective_price' => \DB::table('product_variants')
                            ->selectRaw("{$aggregateFunction}(CASE 
                        WHEN special_price IS NOT NULL AND special_price > 0 AND special_price < price 
                            THEN special_price 
                        ELSE price 
                    END)")
                            ->whereColumn('product_variants.product_id', 'products.id')
                    ])->orderBy('effective_price', $request->sort === 'price_low_high' ? 'asc' : 'desc');
                    break;

                case 'newest':
                    $query->orderBy('products.created_at', 'desc');
                    break;

                default:
                    $query->latest('products.created_at');
            }
        }

        // Pagination
        $perPage = max(1, min(100, (int) ($request->per_page ?? 10)));
        $flashSaleProducts = $query->paginate($perPage);

        // Collect unique attributes from the variants (if needed)
        $uniqueAttributes = $this->getUniqueAttributesFromVariants($flashSaleProducts->pluck('product'));

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => FlashSaleAllProductPublicResource::collection($flashSaleProducts),
            'meta' => new PaginationResource($flashSaleProducts),
            'filters' => $uniqueAttributes,
            'locationFilter' => $useLocationFilter
        ], 200);
    }


    public function products(Request $request)
    {
        if ($request->popular_products) {
            return $this->popularProducts($request);
        }
        if ($request->best_selling) {
            return $this->bestSellingProducts($request);
        }
        if ($request->flash_sale) {
            return $this->flashDealProducts($request);
        }
        if ($request->is_featured) {
            return $this->featuredProducts($request);
        }

        $query = $this->applyPublicCatalogScope(Product::query());
        // Location wise product filter
        $userLat = $request->user_lat;
        $userLng = $request->user_lng;
        $useLocationFilter = false;

        // Apply category filter (multiple categories)
        if (!empty($request->category_id) && is_array($request->category_id)) {
            $allCategoryIds = $this->expandCategoryIds($request->category_id);

            // Apply the category filter
            if (!empty($allCategoryIds)) {
                $query->whereIn('category_id', $allCategoryIds);
            }
        }
        if (!empty($request->brand_id) && is_array($request->brand_id)) {
            $query->whereIn('brand_id', $request->brand_id);
        }
        // Store filter — tekil ID veya CSV/array; magaza sayfasi infinite scroll
        if (!empty($request->store_id)) {
            $storeIds = is_array($request->store_id)
                ? $request->store_id
                : explode(',', (string) $request->store_id);
            $storeIds = array_filter(array_map('intval', $storeIds));
            if (!empty($storeIds)) {
                $query->whereIn('store_id', $storeIds);
            }
        }
        // Apply price range filter
        if (isset($request->min_price) && isset($request->max_price)) {
            $minPrice = $request->min_price;
            $maxPrice = $request->max_price;

            $query->whereHas('variants', function ($q) use ($minPrice, $maxPrice) {
                $q->whereBetween('price', [$minPrice, $maxPrice]);
            });
        }
        // Apply availability filter
        if (isset($request->availability)) {
            $availability = $request->availability;

            if ($availability) {
                $query->whereHas('variants', fn($q) => $q->where('stock_quantity', '>', 0));
            } else {
                $query->whereHas('variants', fn($q) => $q->where('stock_quantity', '=', 0));
            }
        }
        if (!empty($request->type)) {
            if (is_array($request->type)) {
                $query->whereIn('type', $request->type);
            } else {
                $query->where('type', $request->type);
            }
        }
        if (isset($request->min_rating)) {
            $minRating = $request->min_rating;

            // Subquery to calculate the average rating for each product
            $averageRatingSubquery = DB::table('reviews')
                ->select('reviewable_id', DB::raw('AVG(rating) as average_rating'))
                ->where('reviewable_type', Product::class)
                ->where('status', 'approved')
                ->groupBy('reviewable_id');

            // Join the subquery with the products table
            $query->joinSub($averageRatingSubquery, 'product_ratings', function ($join) {
                $join->on('products.id', '=', 'product_ratings.reviewable_id');
            })
                ->where('product_ratings.average_rating', '>=', $minRating);
        }
        if ($userLat && $userLng) {
            $radius = $request->radius ?? 10;
            $baseQuery = clone $query;
            $locationQuery = $query
                ->join('stores', 'stores.id', '=', 'products.store_id')
                ->select('products.*')
                ->selectRaw('
            (6371 * acos(
                cos(radians(?)) *
                cos(radians(stores.latitude)) *
                cos(radians(stores.longitude) - radians(?)) +
                sin(radians(?)) *
                sin(radians(stores.latitude))
            )) AS distance
        ', [$userLat, $userLng, $userLat])
                ->having('distance', '<', $radius)
                ->orderBy('distance');

            if ($locationQuery->take(1)->exists()) {
                $query = $locationQuery;
                $useLocationFilter = true;
            } else {
                // fallback to default query (don't override $query)
                $query = $baseQuery;
                $useLocationFilter = false;
            }
        }
        if (isset($request->sort)) {
            switch ($request->sort) {
                case 'price_low_high':
                case 'price_high_low':
                    $aggregateFunction = $request->sort === 'price_low_high' ? 'MIN' : 'MAX';

                    $query->addSelect([
                        'effective_price' => DB::table('product_variants')
                            ->selectRaw("{$aggregateFunction}(
                    CASE
                WHEN flash_sale_products.id IS NOT NULL THEN
                    CASE flash_sales.discount_type
                        WHEN 'amount' THEN
                            CASE
                                WHEN product_variants.special_price IS NOT NULL AND product_variants.special_price > 0 THEN
                                    product_variants.special_price - flash_sales.discount_amount
                                ELSE
                                    product_variants.price - flash_sales.discount_amount
                            END
                        WHEN 'percentage' THEN
                            CASE
                                WHEN product_variants.special_price IS NOT NULL AND product_variants.special_price > 0 THEN
                                    product_variants.special_price - (product_variants.special_price * flash_sales.discount_amount / 100)
                                ELSE
                                    product_variants.price - (product_variants.price * flash_sales.discount_amount / 100)
                            END
                        ELSE
                            CASE
                                WHEN product_variants.special_price IS NOT NULL AND product_variants.special_price > 0 THEN
                                    product_variants.special_price
                                ELSE
                                    product_variants.price
                            END
                    END

                WHEN product_variants.special_price IS NOT NULL AND product_variants.special_price > 0 AND product_variants.special_price < product_variants.price THEN
                    product_variants.special_price

                ELSE
                    product_variants.price
            END
        )")
                            ->leftJoin('flash_sale_products', function ($join) {
                                $join->on('flash_sale_products.product_id', '=', 'product_variants.product_id');
                            })
                            ->leftJoin('flash_sales', function ($join) {
                                $join->on('flash_sales.id', '=', 'flash_sale_products.flash_sale_id');
                            })
                            ->whereColumn('product_variants.product_id', 'products.id')
                    ])
                        ->orderBy('effective_price', $request->sort === 'price_low_high' ? 'asc' : 'desc');
                    break;

                case 'newest':
                    $query->orderBy('products.created_at', 'desc');
                    break;

                case 'popular':
                    $query->orderBy('products.order_count', 'desc')
                        ->orderBy('products.views', 'desc');
                    break;

                case 'name_asc':
                    $query->orderBy('products.name', 'asc');
                    break;

                case 'name_desc':
                    $query->orderBy('products.name', 'desc');
                    break;

                case 'rating_desc':
                    // Reviews tablosundan AVG(rating); review yoksa 0 (NULL coalesce)
                    $ratingSub = DB::table('reviews')
                        ->select('reviewable_id', DB::raw('AVG(rating) as avg_rating'))
                        ->where('reviewable_type', Product::class)
                        ->where('status', 'approved')
                        ->groupBy('reviewable_id');
                    $query->leftJoinSub($ratingSub, 'sort_ratings', function ($join) {
                        $join->on('products.id', '=', 'sort_ratings.reviewable_id');
                    })->orderByRaw('COALESCE(sort_ratings.avg_rating, 0) DESC')
                      ->orderBy('products.created_at', 'desc'); // tiebreaker
                    break;

                case 'random':
                    // Seed'li random: ayni seed -> ayni siralama. Sonsuz scroll'da
                    // sayfalar tutarli olur (tekrar/eksik urun olmaz). Seed frontend'de
                    // oturum basina uretilip her sayfada ayni gonderilir. Kategoriler
                    // karisik gelir (store/kategori gruplamasi bozulur).
                    $seed = (int) $request->input('seed', 0);
                    if ($seed > 0) {
                        $query->orderByRaw('RAND(?)', [$seed]);
                    } else {
                        $query->inRandomOrder();
                    }
                    break;

                default:
                    $query->latest('products.created_at');
            }
        }

        // "Sadece indirimli" filter — special_price > 0 AND < price olan urunler
        if ($request->boolean('has_discount')) {
            $query->whereHas('variants', function ($q) {
                $q->whereColumn('product_variants.special_price', '<', 'product_variants.price')
                  ->where('product_variants.special_price', '>', 0);
            });
        }

        // Ağırlık filter — products.extracted_weight_gr (urun adindan regex extract)
        if (!empty($request->weight_min) || !empty($request->weight_max)) {
            $query->whereNotNull('products.extracted_weight_gr');
            if (!empty($request->weight_min)) {
                $query->where('products.extracted_weight_gr', '>=', (int) $request->weight_min);
            }
            if (!empty($request->weight_max)) {
                $query->where('products.extracted_weight_gr', '<=', (int) $request->weight_max);
            }
        }
        // Arama: cok kelimeli AND + alaka sirasi (detay: applyRelevanceSearch)
        $this->applyRelevanceSearch($query, $request->search);
        // Pagination
        $perPage = max(1, min(100, (int) ($request->per_page ?? 10)));
        $products = $query->with(['category', 'unit', 'tags', 'store', 'brand',
            'variants' => function ($query) use ($request) {
                $this->applySellableVariantScope($query);
                $shouldRound = shouldRound();

                $discountAmountExpr = $shouldRound
                    ? 'ROUND(fs1.discount_amount)'
                    : 'fs1.discount_amount';

                $discountSpecialPricePercentExpr = $shouldRound
                    ? 'ROUND(product_variants.special_price * fs1.discount_amount / 100)'
                    : '(product_variants.special_price * fs1.discount_amount / 100)';

                $discountBasePricePercentExpr = $shouldRound
                    ? 'ROUND(product_variants.price * fs1.discount_amount / 100)'
                    : '(product_variants.price * fs1.discount_amount / 100)';

                $priceExpr = "
        CASE
            WHEN fsp1.id IS NOT NULL THEN
                CASE fs1.discount_type
                    WHEN 'amount' THEN 
                        CASE 
                            WHEN product_variants.special_price IS NOT NULL AND product_variants.special_price > 0 THEN 
                                product_variants.special_price - $discountAmountExpr
                            ELSE 
                                product_variants.price - $discountAmountExpr
                        END
                    WHEN 'percentage' THEN 
                        CASE 
                            WHEN product_variants.special_price IS NOT NULL AND product_variants.special_price > 0 THEN 
                                product_variants.special_price - $discountSpecialPricePercentExpr
                            ELSE 
                                product_variants.price - $discountBasePricePercentExpr
                        END
                    ELSE 
                        CASE 
                            WHEN product_variants.special_price IS NOT NULL AND product_variants.special_price > 0 THEN 
                                product_variants.special_price
                            ELSE 
                                product_variants.price
                        END
                END
            WHEN product_variants.special_price IS NOT NULL AND product_variants.special_price > 0 AND product_variants.special_price < product_variants.price THEN 
                product_variants.special_price
            ELSE 
                product_variants.price
        END
    ";
                $finalExpr = $shouldRound ? "ROUND($priceExpr)" : "FORMAT($priceExpr, 2)";
                $query->leftJoin('flash_sale_products as fsp1', 'fsp1.product_id', '=', 'product_variants.product_id')
                    ->leftJoin('flash_sales as fs1', 'fs1.id', '=', 'fsp1.flash_sale_id')
                    ->select('product_variants.*')
                    ->selectRaw("$finalExpr as effective_price");

                if ($request->sort === 'price_low_high') {
                    $query->orderByRaw("$finalExpr ASC");
                } elseif ($request->sort === 'price_high_low') {
                    $query->orderByRaw("$finalExpr DESC");
                }

            }
            , 'related_translations'])
            ->paginate($perPage);
        // Extract unique attributes from variants
        $uniqueAttributes = $this->getUniqueAttributesFromVariants($products, $request->input('language', 'en'));
        return response()->json(['messages' => __('messages.data_found'),
            'data' => ProductPublicResource::collection($products),
            'meta' => new PaginationResource($products),
            'filters' => $uniqueAttributes,
            'locationFilter' => $useLocationFilter]);
    }

    protected function getUniqueAttributesFromVariants($products, ?string $languageCode = 'en')
    {
        // 1) Variant'lardan ham attribute haritasini (key => benzersiz degerler) topla.
        //    Bu adimda DB'ye DOKUNULMAZ — eski hal her attribute key icin 1-3 ayri
        //    Translation sorgusu calistiriyordu (apparel kategorilerinde 300+ sorgu /
        //    ~10sn; bkz. /kategori/erkek vakasi). Ceviri tek batch ile asagida cozulur.
        $rawAttributes = [];
        foreach ($products as $product) {
            foreach ($product->variants as $variant) {
                if (empty($variant->attributes)) {
                    continue;
                }
                $variantAttributes = json_decode($variant->attributes, true);
                if (!is_array($variantAttributes)) {
                    continue;
                }
                foreach ($variantAttributes as $key => $value) {
                    if (!isset($rawAttributes[$key])) {
                        $rawAttributes[$key] = [];
                    }
                    if (!in_array($value, $rawAttributes[$key], true)) {
                        $rawAttributes[$key][] = $value;
                    }
                }
            }
        }

        if (empty($rawAttributes)) {
            return [];
        }

        // 2) TUM ProductAttribute ceviri satirlarini TEK sorguda al (tablo kucuk,
        //    ~250 satir) ve bellekte cozumle.
        $allRows = Translation::where('translatable_type', ProductAttribute::class)
            ->get(['translatable_id', 'key', 'language', 'value']);

        // value / lower(value) -> eslesen satir listesi (eski "where value" +
        //    "LOWER(value)" fallback davranisini birebir korur).
        $rowsByValue = [];
        $rowsByLowerValue = [];
        // (translatable_id|key|language) -> value : hedef dildeki key cevirisini cozmek icin.
        $valueByIdKeyLang = [];
        foreach ($allRows as $row) {
            $rowsByValue[$row->value][] = $row;
            $rowsByLowerValue[strtolower($row->value)][] = $row;
            $valueByIdKeyLang[$row->translatable_id . '|' . $row->key . '|' . $row->language] = $row->value;
        }

        // Eslesen adaylar arasindan once istenen dil, sonra 'en', sonra ilk satir.
        $pickMatched = function (array $candidates) use ($languageCode) {
            foreach ($candidates as $c) {
                if ($c->language === $languageCode) {
                    return $c;
                }
            }
            foreach ($candidates as $c) {
                if ($c->language === 'en') {
                    return $c;
                }
            }
            return $candidates[0] ?? null;
        };

        // 3) Final haritayi kur (cikti eski hal ile birebir ayni).
        $attributes = [];
        foreach ($rawAttributes as $key => $values) {
            $candidates = $rowsByValue[$key] ?? $rowsByLowerValue[strtolower($key)] ?? [];
            $matched = $pickMatched($candidates);

            $translatedKey = null;
            if ($matched) {
                $translatedKey = $valueByIdKeyLang[$matched->translatable_id . '|' . $matched->key . '|' . $languageCode] ?? null;
            }

            $finalKey = $translatedKey ?? $key;

            if (!isset($attributes[$finalKey])) {
                $attributes[$finalKey] = [];
            }
            foreach ($values as $value) {
                if (!in_array($value, $attributes[$finalKey], true)) {
                    $attributes[$finalKey][] = $value;
                }
            }
        }

        return $attributes;
    }


    public function productDetails(Request $request, $product_slug)
    {
        // 2026-06-04: Tukenen urunler (variant stok=0) publiclySellable() filtre
        // ile 404 oluyordu — SEO + UX kotu (Cellucor C4 vakasi). Detay sayfasi
        // icin publiclySellable scope kaldirildi; sadece status + soft delete
        // check kaldi. Variant'lar applySellableVariantScope ile zaten filtre
        // ediliyor (tukenmis variant gizli; tek variant ise frontend "Tukendi"
        // gosterir). Listing/search hala applyPublicCatalogScope kullanir.
        // Migration ile uygulama deploy'u kısa süre farklı sürümlerde kalırsa
        // ürün detaylarının tamamı 500 olmasın; tablo hazır değilse alias
        // çözümünü o istek için atla.
        try {
            $canonicalProductId = ProductSlugRedirect::query()
                ->where('old_slug', $product_slug)
                ->value('product_id');
        } catch (\Illuminate\Database\QueryException) {
            $canonicalProductId = null;
        }

        $product = Product::with([
            'store' => function ($query) {
                $query->withCount(['products' => function ($q) {
                    $q->publiclySellable();
                }]);
            },
            'tags',
            'unit',
            // 2026-06-04: Variants da filtersiz cekiliyor — tukenmis variant
            // da detay sayfasinda gosterilsin (kullanici "Bu variant tukendi"
            // bilgisini gormeli, secim yapabilmeli).
            'variants',
            'brand',
            'category',
            'related_translations',
            'fullSpecifications'
        ])
            // 2026-08-18: 'inactive' de servis ediliyor. Tedarikcisi gecici olarak
            // cekilemeyen urunler bu statuye aliniyordu ve sayfalari 404 donuyordu;
            // Googlebot 14 gunde 3.738 kez 404 alip URL'leri indeksten dusuruyordu.
            // Kalici kaldirma hala soft-delete + 410 Gone ile yapilir. Listeleme,
            // arama, kategori ve sitemap publiclySellable() kullandigi icin bu
            // urunler vitrinde gorunmemeye devam eder — sadece dogrudan adresi
            // acilabilir ve "Stokta Yok" olarak gosterilir.
            ->whereIn('status', ['approved', 'inactive'])
            ->whereNull('deleted_at')
            ->where(function ($query) use ($product_slug, $canonicalProductId) {
                $query->where('slug', $product_slug);
                if ($canonicalProductId) {
                    $query->orWhere('id', $canonicalProductId);
                }
            })
            ->first();

        if (!$product) {
            return response()->json([
                'messages' => __('messages.data_not_found'),
                'data' => null,
                'related_products' => [],
            ], 404);
        }

        // Satista olmayan bir urun hicbir yerinde satin alinabilir gorunmemeli.
        // Stok sifirlanmasi yalnizca bu yanit icin gecerli, kaydedilmez: frontend
        // "Stokta Yok" gosterir, sepete ekle kapanir, JSON-LD OutOfStock doner.
        if ($product->status !== 'approved') {
            $product->variants->each(function ($variant): void {
                $variant->stock_quantity = 0;
            });
        }

        if ($product) {
            // Track unique user views
            if (auth('api_customer')->check()) { // If user is logged in
                $user = auth('api_customer')->user();
                // Check if user has already viewed this blog
                $viewExists = ProductView::where('product_id', $product->id)
                    ->where('user_id', $user->id)
                    ->first();
                if (!$viewExists) {
                    // Increment view count for this blog
                    $product->increment('views');
                    // Store the view record in the `blog_views` table
                    ProductView::create([
                        'product_id' => $product->id,
                        'user_id' => $user->id,
                    ]);
                } else {
                    $viewExists->touch();
                }
            } else {
                // For guests, you can track by IP address
                $ipAddress = $request->ip();
                $viewExists = ProductView::where('product_id', $product->id)
                    ->where('ip_address', $ipAddress)
                    ->first();
                if (!$viewExists) {
                    // Increment view count for this blog
                    $product->increment('views');
                    // Store the view record with the IP address
                    ProductView::create([
                        'product_id' => $product->id,
                        'ip_address' => $ipAddress,
                    ]);
                } else {
                    $viewExists->touch();
                }
            }
        }
        $availableLocales = $product->translations()
            ->where('key', 'name')
            ->whereIn('language', ['tr', 'en'])
            ->whereNotNull('value')
            ->where('value', '!=', '')
            ->pluck('language')
            ->push('tr')
            ->unique()
            ->values();

        return response()->json([
            'messages' => __('messages.data_found'),
            'data' => new ProductDetailsPublicResource($product),
            'canonical_slug' => $product->slug !== $product_slug ? $product->slug : null,
            'locales' => $availableLocales,
            'related_products' => RelatedProductPublicResource::collection($product->relatedProductsWithCategoryFallback())
        ], 200);
    }

    public function recentlyViewedProducts(Request $request)
    {
        if (!auth('api_customer')->check()) {
            return response()->json([
                'messages' => __('messages.data_found'),
                'data' => [],
            ], 200);
        }

        $perPage = (int) ($request->per_page ?? 12);
        $productIds = ProductView::where('user_id', auth('api_customer')->id())
            ->latest()
            ->pluck('product_id')
            ->unique()
            ->values();

        if ($productIds->isEmpty()) {
            return response()->json([
                'messages' => __('messages.data_found'),
                'data' => [],
            ], 200);
        }

        $products = Product::whereIn('id', $productIds)
            ->publiclySellable()
            ->with([
                'variants' => fn ($query) => $this->applySellableVariantScope($query),
                'store',
                'brand',
                'category',
                'related_translations',
                'flashSaleProduct.flashSale',
            ])
            ->get()
            ->sortBy(fn($product) => $productIds->search($product->id))
            ->take($perPage)
            ->values();

        return response()->json([
            'messages' => __('messages.data_found'),
            'data' => ProductPublicResource::collection($products),
        ], 200);
    }

    public
    function newArrivals(Request $request)
    {
        $query = $this->applyPublicCatalogScope(Product::query());

        if ($request->has('id') && !empty($request->id)) {

            $product = $query->with([
                'variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                'store',
            ])->findOrFail($request->id);

            return response()->json([
                'message' => __('messages.data_found'),
                'data' => new ProductDetailsPublicResource($product),
                'related_products' => RelatedProductPublicResource::collection($product->relatedProductsWithCategoryFallback()),
            ], 200);

        }

        if (!empty($request->category_id)) {
            $query->where('category_id', $request->category_id);
        }

        if (!empty($request->min_price) && !empty($request->max_price)) {
            $query->whereHas('variants', function ($q) use ($request) {
                $q->whereBetween('price', [$request->min_price, $request->max_price]);
            });
        }

        if (!empty($request->availability)) {
            $availability = $request->availability;
            $query->whereHas('variants', fn($q) => $q->where('stock_quantity', $availability ? '>' : '=', 0));
        }


        $products = $query
            ->orderByDesc('products.is_hero')
            ->with([
                'variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                'store',
                'category',
            ])
            ->latest()
            ->paginate(max(1, min(100, (int) ($request->per_page ?? 10))));

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => NewArrivalPublicResource::collection($products),
            'meta' => new PaginationResource($products),
        ], 200);

    }

    public
    function topRatedProducts(Request $request)
    {
        $query = $this->applyPublicCatalogScope(Product::query());

        if ($request->has('id') && !empty($request->id)) {

            $product = $query->with([
                'variants' => fn ($variantQuery) => $this->applySellableVariantScope($variantQuery),
                'store',
                'category',
            ])->findOrFail($request->id);

            return response()->json([
                'message' => __('messages.data_found'),
                'data' => new ProductDetailsPublicResource($product),
                'related_products' => RelatedProductPublicResource::collection($product->relatedProductsWithCategoryFallback()),
            ], 200);

        }

        // Apply filters
        if (!empty($request->category_id)) {
            $query->where('category_id', $request->category_id);
        }

        if (!empty($request->min_price) && !empty($request->max_price)) {
            $query->whereHas('variants', function ($q) use ($request) {
                $q->whereBetween('price', [$request->min_price, $request->max_price]);
            });
        }

        if (!empty($request->availability)) {
            $query->whereHas('variants', fn($q) => $q->where('stock_quantity', '>', 0));
        }

        $products = $query
            ->with(['variants', 'store', 'category'])
            ->with(['variants' => fn ($query) => $this->applySellableVariantScope($query)])
            ->leftJoin('reviews', function ($join) {
                $join->on('products.id', '=', 'reviews.reviewable_id')
                    ->where('reviews.reviewable_type', '=', Product::class)
                    ->where('reviews.status', '=', 'approved');
            })
            ->select([
                'products.id',
                'products.category_id',
                'products.name',
                'products.slug',
                'products.image',
                'products.store_id',
                'products.status',
                DB::raw('COALESCE(AVG(reviews.rating), 0) as avg_rating')
            ])
            ->groupBy([
                'products.id',
                'products.category_id',
                'products.name',
                'products.slug',
                'products.image',
                'products.store_id',
                'products.status'
            ])
            ->orderByDesc('avg_rating')
            ->paginate(max(1, min(100, (int) ($request->per_page ?? 10))));

        return response()->json([
            'message' => __('messages.data_found'),
            'data' => TopRatedProductPublicResource::collection($products),
            'meta' => new PaginationResource($products),
        ], 200);

    }

    public
    function productCategoryList(Request $request)
    {
        try {
            // Kategoriler bot saldirisi hedefi degil (DB'de bounded ~700 kayit,
            // tree query'leri agir degil). Cap 1000 — frontend useCategoryQuery
            // per_page:1000 ile cagiriyor; onceki min(200,...) cap'i kategori
            // listesini truncate ediyor, header'da cogu kategori "yok"
            // gibi gozukuyordu.
            $per_page = max(1, min(1000, (int) ($request->per_page ?? 100)));
            $language = $request->language ?? DEFAULT_LANGUAGE;
            $search = $request->search;
            $sort = $request->sort ?? 'asc';
            $sortField = $request->sortField ?? 'id';
            $type = $request->type;
            $all = $request->all ?? false;
            $parentId = $request->parent_id;
            $hasProducts = $request->boolean('has_products', false);
            $cacheVersion = Cache::get('public-catalog:version', '1');
            $cacheKey = 'public_product_category_list:v2:' . $cacheVersion . ':'
                . md5(json_encode($request->query()));

            if ($request->isMethod('GET') && Cache::has($cacheKey)) {
                return response()->json(Cache::get($cacheKey), 200)
                    ->header('X-Category-Cache', 'HIT');
            }

            $categoryStats = DB::table('products')
                ->join('product_variants', 'product_variants.product_id', '=', 'products.id')
                ->join('stores', 'stores.id', '=', 'products.store_id')
                ->select(
                    'products.category_id',
                    DB::raw('COUNT(DISTINCT products.id) as products_count'),
                    DB::raw("SUBSTRING_INDEX(GROUP_CONCAT(products.image ORDER BY products.id DESC SEPARATOR '||'), '||', 1) as representative_product_image")
                )
                ->whereNull('products.deleted_at')
                ->where('products.status', 'approved')
                ->whereNotNull('products.image')
                ->where('products.image', '!=', '')
                ->whereNull('product_variants.deleted_at')
                ->where('product_variants.status', 1)
                ->where('product_variants.stock_quantity', '>', 0)
                ->where(function ($query) {
                    $query->where('product_variants.price', '>', 0)
                        ->orWhere('product_variants.special_price', '>', 0);
                })
                ->where('stores.status', 1)
                ->whereNull('stores.deleted_at')
                // Product model'deki storeOrderLimit global scope ile uyumlu:
                // commission magazalar her zaman OK; subscription magazalar
                // sadece aktif subscription varsa sayilir. Bu filter olmayinca
                // suresi dolmus subscription magazalarinin urunleri sayilarak
                // pc>0 gosterilir ama products() endpoint'i 0 doner (kullanici
                // bos kategori sayfasi gorur).
                ->where(function ($q) {
                    $q->where('stores.subscription_type', 'commission')
                      ->orWhere(function ($q2) {
                          $q2->where('stores.subscription_type', 'subscription')
                             ->whereExists(function ($sub) {
                                 $sub->select(DB::raw(1))
                                     ->from('store_subscriptions')
                                     ->whereColumn('store_subscriptions.store_id', 'stores.id')
                                     ->where('store_subscriptions.status', 1)
                                     ->whereDate('store_subscriptions.expire_date', '>=', now())
                                     ->where('store_subscriptions.order_limit', '>', 0);
                             });
                      });
                })
                ->groupBy('products.category_id');

            $categoryStatsMap = $categoryStats->get()->keyBy('category_id');

            $categories = ProductCategory::with([
                'translations' => function ($q) use ($language) {
                    $q->where('language', $language);
                },
            ])->leftJoin('translations', function ($join) use ($language) {
                $join->on('product_category.id', '=', 'translations.translatable_id')
                    ->where('translations.translatable_type', '=', ProductCategory::class)
                    ->where('translations.language', '=', $language)
                    ->where('translations.key', '=', 'category_name');
            });

            if ($sortField === 'products_count') {
                $categories->leftJoinSub($categoryStats, 'category_stats', function ($join) {
                    $join->on('category_stats.category_id', '=', 'product_category.id');
                })->select(
                    'product_category.*',
                    DB::raw('COALESCE(translations.value, product_category.category_name) as category_name'),
                    DB::raw('COALESCE(category_stats.products_count, 0) as products_count'),
                    DB::raw('category_stats.representative_product_image as representative_product_image')
                );
            } else {
                $categories->select(
                    'product_category.*',
                    DB::raw('COALESCE(translations.value, product_category.category_name) as category_name')
                );
            }

            if ($type) {
                $types = array_filter(array_map('trim', explode(',', $type)));
                if (!empty($types)) {
                    $categories->where(function ($q) use ($types) {
                        $q->whereIn('product_category.type', $types)
                          ->orWhereNull('product_category.type');
                    });
                }
            }

            if ($search) {
                $categories->where(function ($query) use ($search) {
                    $query->where('translations.value', 'like', "%{$search}%")
                        ->orWhere('product_category.category_name', 'like', "%{$search}%");
                });
            }

            $attachStats = function (iterable $models) use ($categoryStatsMap): array {
                $mediaIds = [];
                foreach ($models as $model) {
                    $stat = $categoryStatsMap->get($model->id);
                    $model->setAttribute('products_count', (int) ($stat->products_count ?? 0));
                    $model->setAttribute('representative_product_image', $stat->representative_product_image ?? null);
                    foreach ([$model->category_thumb, $model->category_banner, $model->representative_product_image] as $mediaId) {
                        if (!empty($mediaId)) {
                            $mediaIds[] = $mediaId;
                        }
                    }
                }
                return $mediaIds;
            };

            // Apply sorting and pagination
            if ($all) {
                $categories = $categories
                    ->where('product_category.status', 1)
                    ->orderBy($sortField, $sort)
                    ->paginate($per_page);

                $mediaIds = $attachStats($categories->items());
                com_preload_attachments($mediaIds);
                try {
                    $payload = [
                        'message' => __('messages.data_found'),
                        'data' => ProductCategoryPublicResource::collection($categories)->resolve($request),
                        'meta' => (new PaginationResource($categories))->resolve($request)
                    ];
                } finally {
                    com_clear_attachment_cache();
                }

                if ($request->isMethod('GET')) {
                    Cache::put($cacheKey, $payload, now()->addMinutes(30));
                }

                return response()->json($payload, 200)
                    ->header('X-Category-Cache', 'MISS');
            }

            // Non-all mode: filter by parent_id or root categories
            if ($parentId) {
                $categories->where('product_category.parent_id', $parentId);
            } else {
                $categories->whereNull('product_category.parent_id');
            }

            // Optionally filter to only categories that have products directly
            if ($hasProducts) {
                $activeIds = $categoryStatsMap->keys()->all();
                if (empty($activeIds)) {
                    $categories->whereRaw('1 = 0');
                } else {
                    $categories->whereIn('product_category.id', $activeIds);
                }
            }

            $categories = $categories
                ->where('product_category.status', 1)
                ->orderBy($sortField, $sort)
                ->paginate($per_page);

            $rootItems = $categories->items();
            $mediaIds = $attachStats($rootItems);

            if (!empty($rootItems)) {
                $descendants = ProductCategory::whereNotNull('parent_id')
                    ->with([
                        'translations' => function ($q) use ($language) {
                            $q->where('language', $language);
                        },
                    ])
                    ->orderBy('id')
                    ->get();

                $mediaIds = array_merge($mediaIds, $attachStats($descendants));
                $byParent = $descendants->groupBy('parent_id');

                $hydrateChildren = function ($node, array $visited) use (&$hydrateChildren, $byParent): void {
                    $visited[$node->id] = true;
                    $children = $byParent->get($node->id, collect())
                        ->filter(fn ($child) => !isset($visited[$child->id]))
                        ->values();
                    foreach ($children as $child) {
                        $hydrateChildren($child, $visited);
                    }
                    $node->setRelation('childrenRecursive', $children);
                };

                foreach ($rootItems as $root) {
                    $hydrateChildren($root, []);
                }
            }

            com_preload_attachments($mediaIds);
            try {
                $payload = [
                    'message' => __('messages.data_found'),
                    'data' => ProductCategoryResource::collection($categories)->resolve($request),
                    'meta' => (new PaginationResource($categories))->resolve($request)
                ];
            } finally {
                com_clear_attachment_cache();
            }

            if ($request->isMethod('GET')) {
                Cache::put($cacheKey, $payload, now()->addMinutes(30));
            }

            return response()->json($payload, 200)
                ->header('X-Category-Cache', 'MISS');
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public
    function categoryWiseProducts(Request $request)
    {
        try {
            $query = $this->applyPublicCatalogScope(Product::query());
            // Apply category filter
            if (isset($request->category_id)) {
                $query->whereIn('category_id', $this->expandCategoryIds([(int) $request->category_id]));
            }
            // Apply price range filter
            if (isset($request->min_price) && isset($request->max_price)) {
                $minPrice = $request->min_price;
                $maxPrice = $request->max_price;

                $query->whereHas('variants', function ($q) use ($minPrice, $maxPrice) {
                    $q->whereBetween('price', [$minPrice, $maxPrice]);
                });
            }
            // Apply brand filter
            if (isset($request->brand_id)) {
                $query->where('brand_id', $request->brand_id);
            }
            // Apply availability filter
            if (isset($request->availability)) {
                $availability = $request->availability;

                if ($availability) {
                    $query->whereHas('variants', fn($q) => $q->where('stock_quantity', '>', 0));
                } else {
                    $query->whereHas('variants', fn($q) => $q->where('stock_quantity', '=', 0));
                }
            }
            // Apply sorting
            if (isset($request->sort)) {
                switch ($request->sort) {
                    case 'price_low_high':
                        $query->orderByHas('variants', fn($q) => $q->orderBy('price', 'asc'));
                        break;

                    case 'price_high_low':
                        $query->orderByHas('variants', fn($q) => $q->orderBy('price', 'desc'));
                        break;

                    case 'newest':
                        $query->orderBy('created_at', 'desc');
                        break;

                    default:
                        $query->latest();
                }
            }
            // Pagination
            $perPage = max(1, min(100, (int) ($request->per_page ?? 10)));
            $products = $query->with([
                'category', 'unit', 'tags', 'store', 'brand', 'related_translations',
                'variants' => fn ($query) => $this->applySellableVariantScope($query),
            ])->paginate($perPage);

            return response()->json([
                'message' => 'Products fetched successfully',
                'data' => ProductPublicResource::collection($products),
                'meta' => new PaginationResource($products)
            ], 200);

        } catch (\Exception $e) {
            // Return an error response
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function sliders(Request $request)
    {       

        $sliders = Slider::where('status', 1)
            ->where('platform', $request->platform)
            ->orderBy('order', 'asc')
            ->paginate(50);

        // Check if sliders exist
        if ($sliders->isEmpty()) {
            return response()->json([
                'message' => __('messages.data_not_found'),
            ], 204);
        }

        return response()->json([
            'status' => 'success',
            'status_code' => 200,
            'sliders' => SliderPublicResource::collection($sliders->items()),
        ], 200);
    }

    public
    function banners(Request $request)
    {
        $language = $request->language ?? 'en';
        $activeTheme = config('themes.active_theme') ?? config('themes.default_theme', 'theme_one');
        $themeName = $request->theme_name ?? $activeTheme;

        // Fetch banners with translation eager-loaded
        $now = now();
        $banners = Banner::with([
            'related_translations' => function ($query) use ($language) {
                $query->where('language', $language)
                    ->whereIn('key', ['title', 'description', 'button_text']);
            },
            'placements' => function ($query) use ($now) {
                $query->currentlyActive($now)->orderBy('sort_order')->orderBy('id');
            },
        ])
            ->currentlyActive($now)
            ->where('theme_name', $themeName)
            ->where('location', 'home_page')
            ->orderBy('desktop_row')
            ->orderBy('desktop_columns')
            ->orderBy('type')
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();

        // Transform and group by type
        $transformed = BannerPublicResource::collection($banners)->toArray($request);
        $grouped = collect($transformed)->groupBy('type');

        return response()->json($grouped);
    }

    public function bannerSlots(Request $request)
    {
        $language = $request->language ?? 'tr';
        $activeTheme = config('themes.active_theme') ?? config('themes.default_theme', 'theme_one');
        $themeName = $request->theme_name ?? $activeTheme;
        $device = $request->input('device', 'all');
        $audience = $request->input('audience', 'all');
        $now = now();

        $placements = \App\Models\BannerPlacement::with([
            'banner.related_translations' => function ($query) use ($language) {
                $query->where('language', $language)
                    ->whereIn('key', ['title', 'description', 'button_text']);
            },
        ])
            ->currentlyActive($now)
            ->whereHas('banner', function ($query) use ($themeName, $now) {
                $query->currentlyActive($now)
                    ->where('location', 'home_page')
                    ->where(function ($t) use ($themeName) {
                        $t->where('theme_name', $themeName)->orWhere('theme_name', 'default');
                    });
            })
            ->when(in_array($device, ['desktop', 'mobile'], true), function ($q) use ($device) {
                $q->whereIn('device_visibility', ['all', $device]);
            })
            ->when(in_array($audience, ['guest', 'authenticated'], true), function ($q) use ($audience) {
                $q->whereIn('target_audience', ['all', $audience]);
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach (\App\Support\BannerSlotRegistry::keys() as $key) {
            $grouped[$key] = [];
        }

        foreach ($placements as $placement) {
            if (!$placement->banner || !isset($grouped[$placement->slot_key])) {
                continue;
            }
            $bannerData = (new BannerPublicResource($placement->banner))->toArray($request);
            $grouped[$placement->slot_key][] = array_merge($bannerData, [
                'placement_id' => $placement->id,
                'slot_key' => $placement->slot_key,
                'sort_order' => $placement->sort_order,
                'columns' => $placement->columns,
                'device_visibility' => $placement->device_visibility,
                'target_audience' => $placement->target_audience,
            ]);
        }

        return response()->json([
            'slots' => \App\Support\BannerSlotRegistry::all(),
            'placements' => $grouped,
        ]);
    }


    public
    function areas()
    {
        $areas = StoreArea::where('status', 1)->latest()->get();
        return response()->json(ComAreaListForDropdownResource::collection($areas));
    }

    public
    function tags()
    {
        $tags = Tag::all();
        return TagPublicResource::collection($tags);
    }

    public
    function productAttributes()
    {
        $attributes = ProductAttribute::where('status', 1)
            ->with(['attribute_values', 'related_translations'])
            ->get();
        return response()->json(\App\Http\Resources\Product\ProductAttributeResource::collection($attributes));
    }

    public
    function brands(Request $request)
    {
        // If request has limit
        $limit = $request->limit ?? 10;
        // If request has language
        $language = $request->language ?? DEFAULT_LANGUAGE;
        //Search parameters
        $search = $request->search;
        // Extract brands table with translations table with condition
        $brands = ProductBrand::leftJoin('translations', function ($join) use ($language) {
            $join->on('product_brand.id', '=', 'translations.translatable_id')
                ->where('translations.translatable_type', '=', ProductBrand::class)
                ->where('translations.language', '=', $language)
                ->where('translations.key', '=', 'brand_name');
        })
            ->select(
                'product_brand.*',
                DB::raw('COALESCE(translations.value, product_brand.brand_name) as brand_name')
            );

        // Apply search filter if search parameter exists
        if ($search) {
            $brands->where(function ($query) use ($search) {
                $query->where('translations.value', 'like', "%{$search}%")
                    ->orWhere('product_brand.brand_name', 'like', "%{$search}%");
            });
        }

        // Apply sorting and pagination
        $brands = $brands->orderBy($request->sortField ?? 'id', $request->sort ?? 'asc')
            ->paginate($limit);

        // Return a collection of ProductBrandResource (including the image)
        return response()->json(ProductBrandPublicResource::collection($brands));
    }

    public
    function storeTypes()
    {
        $storeTypes = StoreType::where('status', 1)->get();

        return response()->json(StoreTypeDropdownPublicResource::collection($storeTypes));
    }

    public
    function behaviourList()
    {
        $behaviours = collect(Behaviour::cases())->map(function ($behaviour) {
            return [
                'value' => $behaviour->value,
                'label' => ucfirst(str_replace('-', ' ', $behaviour->value)),
            ];
        });
        return response()->json(BehaviourPublicResource::collection($behaviours));
    }

    public
    function units()
    {
        $units = Unit::all();
        return response()->json(ProductUnitPublicResource::collection($units));
    }

    public
    function customers(Request $request)
    {
        $query = Customer::where('status', 1);

        if ($request->search) {
            $query->where(function ($q) use ($request) {
                $q->where('first_name', 'LIKE', '%' . $request->search . '%')
                    ->orWhere('last_name', 'LIKE', '%' . $request->search . '%');
            });
        }

        $customers = $query->orderBy('first_name')->limit(50)->get();

        return response()->json(CustomerPublicResource::collection($customers));
    }

    public function orderRefundReasons(Request $request)
    {
        $filters = [
            'per_page' => $request->per_page,
            'search' => $request->search,
        ];
        $reasons = $this->orderRefundRepo->order_refund_reason_list($filters);
        return response()->json([
            'data' => OrderRefundReasonResource::collection($reasons),
            'meta' => new PaginationResource($reasons)
        ], 200);
    }


    public function coupons(Request $request)
    {
        $query = CouponLine::query()
            ->where('coupon_code', '<>', AbandonedCartRecoveryOffer::LEGACY_CODE)
            ->where('coupon_code', 'not like', AbandonedCartRecoveryOffer::PREFIX . '%');

        // Filter by discount type
        if ($request->filled('discount_type')) {
            $query->where('discount_type', $request->discount_type);
        }

        // Sorting by discount (highest to lowest)
        if ($request->sort_by_discount) {
            $query->orderBy('discount', 'desc');
        }

        // Filter by date range (start_date & end_date)
        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('start_date', [$request->start_date, $request->end_date]);
        } elseif ($request->filled('start_date')) {
            $query->whereDate('start_date', '>=', $request->start_date);
        } elseif ($request->filled('end_date')) {
            $query->whereDate('end_date', '<=', $request->end_date);
        }

        // Filter for coupons expiring soon (default: within 2 days)
        if ($request->filled('expire_soon') && $request->expire_soon) {
            $days = $request->input('expire_soon_days', 2); // Default to 2 days
            $query->whereBetween('end_date', [now(), now()->addDays($days)]);
        }

        // Search by coupon title & description
        if ($request->filled('search')) {
            $searchTerm = '%' . $request->search . '%';
            $query->whereHas('coupon', function ($q) use ($searchTerm) {
                $q->where('title', 'like', $searchTerm)
                    ->orWhere('description', 'like', $searchTerm);
            });
        }

        // Sorting by newest (default: descending)
        if ($request->filled('newest') && $request->newest) {
            $query->orderBy('created_at', 'desc');
        } else {
            $query->orderBy('created_at', 'asc');
        }

        // Pagination — per_page'i mutlaka int'e cast et: non-numeric gelirse
        // paginate()->forPage($page, $perPage) Builder.php:3116'da string*int
        // aritmetiginde "A non-numeric value encountered" FatalError'a duser.
        // Bot trafigi bu yuzden gunde on binlerce 500 ureti yordu.
        $perPage = max(1, min(100, (int) $request->input('per_page', 10)));
        $today = now()->toDateString();
        if (auth('api_customer')->check()) {
            $customerId = auth('api_customer')->user()->id;
            $coupon = $query->with('coupon.related_translations')
                ->whereHas('coupon', function ($q) {
                    $q->where('status', 1);
                })
                ->where('status', 1)
                ->whereDate('start_date', '<=', $today)
                ->whereDate('end_date', '>=', $today)
                ->where(function ($q) use ($customerId) {
                    $q->whereNull('customer_id')
                      ->orWhere('customer_id', $customerId);
                })
                ->paginate($perPage);
        } else {
            $coupon = $query->with('coupon.related_translations')
                ->whereHas('coupon', function ($q) {
                    $q->where('status', 1);
                })
                ->where('status', 1)
                ->whereDate('start_date', '<=', $today)
                ->whereDate('end_date', '>=', $today)
                ->whereNull('customer_id')
                ->paginate($perPage);
        }

        return response()->json([
            'data' => CouponPublicResource::collection($coupon),
            'meta' => new PaginationResource($coupon)
        ], 200);
    }


    public function page(Request $request, $slug)
    {
        $activeTheme = config('themes.active_theme') ?? config('themes.default_theme', 'default');
        $requestTheme = $request->theme_name ?? $activeTheme;

        $page = Page::with('related_translations')
            ->where('slug', $slug)
            ->where('theme_name', $requestTheme)
            ->where('status', 'publish')
            ->first();

        if (!$page) {
            $page = Page::with('related_translations')
                ->where('slug', $slug)
                ->where('status', 'publish')
                ->first();
        }

        if (!$page) {
            return response()->json([
                'message' => __('messages.data_not_found')
            ], 404);
        }

        if ($page->slug === 'about') {
            $content = is_string($page->content)
                ? json_decode($page->content, true)
                : $page->content;

            $content = is_array($content) ? jsonImageModifierFormatter($content) : [];

            $page->content = $content;

            return response()->json(new AboutUsPublicResource($page));
        }

        if ($page->slug === 'contact') {
            $content = is_string($page->content)
                ? json_decode($page->content, true)
                : $page->content;

            $content = is_array($content) ? jsonImageModifierFormatter($content) : [];

            $page->content = $content;

            return response()->json(new ContactUsPublicResource($page));
        }

        if ($page->slug === 'become-a-seller') {
            $content = is_string($page->content)
                ? json_decode($page->content, true)
                : $page->content;

            $content = is_array($content) ? jsonImageModifierFormatter($content) : [];

            $page->content = $content;

            return response()->json(new BecomeSellerPublicResource($page));
        }

        return response()->json(new PrivacyPolicyResource($page));
    }

    public function becomeASeller()
    {
        $active_theme = config('themes.active_theme') ?? config('themes.default_theme');
        $page = Page::with('related_translations')
            ->where('theme_name', $active_theme)
            ->where('slug', 'become-a-seller')
            ->where('status', 'publish')
            ->first();

        if (!$page) {
            $page = Page::with('related_translations')
                ->where('slug', 'become-a-seller')
                ->where('status', 'publish')
                ->first();
        }

        if (!$page) {
            return response()->json([
                'message' => __('messages.data_not_found')
            ], 404);
        }

        $content = $page->content;

        if (is_string($content)) {
            $content = json_decode($content, true);
        }

        $content = is_array($content) ? jsonImageModifierFormatter($content) : [];
        $page->content = $content;

        return response()->json(new BecomeSellerPublicResource($page));
    }

    public
    function pages(Request $request)
    {
        $pages = Page::with('related_translations')
            ->where('status', 'publish')
            ->take(500)->get();

        return response()->json([
            'all_pages' => PageListResource::collection($pages),
        ]);
    }

    public
    function storeWiseProducts(Request $request)
    {
        // Base query
        $query = $this->applyPublicCatalogScope(Product::with('store'));

        // Apply search filter
        if ($request->has('search') && !empty($request->search)) {
            $query->where('name', 'LIKE', '%' . $request->search . '%');
        }

        // Apply store filter
        if ($request->has('store_id') && !empty($request->store_id)) {
            $query->where('store_id', $request->store_id);
        }

        // Apply category filter
        if ($request->has('category_id') && !empty($request->category_id)) {
            $query->where('category_id', $request->category_id);
        }

        // Apply store type filter
        if ($request->has('store_type') && !empty($request->store_type)) {
            $query->whereHas('store', function ($q) use ($request) {
                $q->where('store_type', $request->store_type);
            });
        }

        // Select specific fields
        $query->select('id', 'name', 'store_id', 'category_id');

        // Paginate results dynamically
        $perPage = $request->per_page ?? 20;
        if ($request->filled('per_page')) {
            $products = $query->paginate($perPage);
            return response()->json([
                'status' => true,
                'data' => StoreWiseProductDropdownResource::collection($products),
                'meta' => new PaginationResource($products),
            ]);
        } else {
            $products = $query->get();
            return response()->json([
                'status' => true,
                'data' => StoreWiseProductDropdownResource::collection($products),
            ]);
        }
    }

    public
    function checkOutPageExtraInfo(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'product_ids' => 'nullable|array',
            'product_ids.*' => 'exists:products,id'
        ]);

        if ($validator->fails()) {
            return response()->json($validator->errors(), 422);
        }

        $flashDealProducts = FlashSaleProduct::with(['flashSale', 'product'])
            ->whereIn('product_id', $request->product_ids ?? [])
            ->get();

        $systemCommissionSettings = SystemCommission::first();
        if (!$systemCommissionSettings) {
            $systemCommissionSettings = new SystemCommission([
                'order_additional_charge_enable_disable' => false,
                'order_additional_charge_name' => null,
                'order_additional_charge_amount' => 0,
                'order_include_tax_amount' => false,
                'order_shipping_charge' => 0,
                'free_shipping_min_order_value' => 0,
            ]);
        }

        $additionalCharge = [
            'order_additional_charge_enable_disable' => $systemCommissionSettings->order_additional_charge_enable_disable,
            'order_additional_charge_name' => $systemCommissionSettings->order_additional_charge_name,
            'order_additional_charge_amount' => $systemCommissionSettings->order_additional_charge_amount,
        ];

        $activeShippingCampaign = ShippingCampaign::where('status', true)->first();
        $freeShippingMinValue = $activeShippingCampaign
            ? (float) $activeShippingCampaign->min_order_value
            : (float) ($systemCommissionSettings->free_shipping_min_order_value ?? 0);

        $shippingCampaign = [
            'minimum_shipping_charge' => (float) ($systemCommissionSettings->order_shipping_charge ?? 0),
            'free_shipping_min_order_value' => $freeShippingMinValue,
        ];

        $cashOnDeliveryAllowed = $this->isCashOnDeliveryAllowedForProducts((array) ($request->product_ids ?? []));

        return response()->json([
            'flash_sale' => $flashDealProducts->map(function ($item) {
                return [
                    'flash_sale_id' => $item->flashSale?->id,
                    'discount_type' => $item->flashSale?->discount_type,
                    'discount_amount' => $item->flashSale?->discount_amount,
                    'purchase_limit' => $item->flashSale?->purchase_limit,
                ];
            })
                ->unique('flash_sale_id') // keep only unique flash sales
                ->values(),
            'flash_sale_products' => FlashSaleAllProductPublicResource::collection($flashDealProducts),
            'additional_charge' => $additionalCharge,
            'shipping_campaign' => $shippingCampaign,
            'order_include_tax_amount' => $systemCommissionSettings->order_include_tax_amount,
            'cash_on_delivery_allowed' => $cashOnDeliveryAllowed,
        ]);
    }

    private function isCashOnDeliveryAllowedForProducts(array $productIds): bool
    {
        if (empty($productIds)) {
            return false;
        }

        $ids = collect($productIds)
            ->filter(fn($id) => is_numeric($id))
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if (empty($ids)) {
            return false;
        }

        $products = Product::query()
            ->with('store:id,store_type')
            ->whereIn('id', $ids)
            ->get(['id', 'store_id', 'cash_on_delivery']);

        if ($products->count() !== count($ids)) {
            return false;
        }

        foreach ($products as $product) {
            $storeType = strtolower((string) ($product->store?->store_type ?? ''));
            $codEnabled = (int) ($product->cash_on_delivery ?? 0) > 0;

            if (!$codEnabled) {
                return false;
            }

            if (!in_array($storeType, self::CASH_ON_DELIVERY_ALLOWED_STORE_TYPES, true)) {
                return false;
            }
        }

        return true;
    }
}
