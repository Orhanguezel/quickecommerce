<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Controller;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\Payment\InstallmentEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminInstallmentController extends Controller
{
    public function __construct(
        private readonly InstallmentEligibilityService $eligibilityService,
    ) {
    }

    /**
     * GET /api/v1/admin/installments/categories
     * Kategori bazlı taksit kurallarını ve ödeme rapor özetini döner.
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $onlyRoots = $request->boolean('roots_only', false);

        $query = ProductCategory::query()
            ->select(
                'id',
                'parent_id',
                'category_name',
                'category_slug',
                'status',
                'installment_allowed',
                'max_installment',
                'installment_note'
            )
            ->orderByRaw('parent_id IS NOT NULL')
            ->orderBy('id');

        if ($onlyRoots) {
            $query->whereNull('parent_id');
        }
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('category_name', 'like', "%{$search}%")
                    ->orWhere('category_slug', 'like', "%{$search}%");
            });
        }

        $categories = $query->limit(500)->get()->map(function (ProductCategory $cat) {
            $resolved = $this->eligibilityService->resolveForCategory((int) $cat->id);

            return [
                'id' => (int) $cat->id,
                'parent_id' => $cat->parent_id ? (int) $cat->parent_id : null,
                'category_name' => $cat->category_name,
                'category_slug' => $cat->category_slug,
                'status' => (int) $cat->status,
                'installment_allowed' => $cat->installment_allowed !== null ? (bool) $cat->installment_allowed : null,
                'max_installment' => $cat->max_installment !== null ? (int) $cat->max_installment : null,
                'installment_note' => $cat->installment_note,
                'effective_allowed' => $resolved['allowed'],
                'effective_max_installment' => $resolved['max_installment'],
                'effective_reason' => $resolved['reason'],
                'inherited' => $resolved['inherited'],
            ];
        })->values();

        $days = max(1, min(365, (int) $request->query('days', 30)));
        $since = now()->subDays($days);

        $report = DB::table('order_masters')
            ->where('payment_gateway', 'iyzico')
            ->where('payment_status', 'paid')
            ->where('created_at', '>=', $since)
            ->select(
                'installment_count',
                DB::raw('COUNT(*) as orders_count'),
                DB::raw('ROUND(SUM(order_amount), 2) as base_volume'),
                DB::raw('ROUND(SUM(paid_amount), 2) as paid_volume'),
                DB::raw('ROUND(SUM(installment_fee_amount), 2) as fee_volume')
            )
            ->groupBy('installment_count')
            ->orderBy('installment_count')
            ->get();

        return response()->json([
            'categories' => $categories,
            'report' => [
                'days' => $days,
                'by_installment' => $report,
            ],
        ]);
    }

    /**
     * PUT /api/v1/admin/installments/categories/{id}
     */
    public function updateCategoryRule(Request $request, int $id): JsonResponse
    {
        $category = ProductCategory::find($id);
        if (! $category) {
            return response()->json(['message' => __('messages.data_not_found')], 404);
        }

        $data = $request->validate([
            'installment_allowed' => ['nullable', 'boolean'],
            'max_installment' => ['nullable', 'integer', 'min:1', 'max:12'],
            'installment_note' => ['nullable', 'string', 'max:255'],
        ]);

        if (array_key_exists('installment_allowed', $data) && $data['installment_allowed'] === false) {
            $data['max_installment'] = 1;
        }

        $category->installment_allowed = $data['installment_allowed'] ?? null;
        $category->max_installment = $data['max_installment'] ?? null;
        $category->installment_note = $data['installment_note'] ?? null;
        $category->save();

        Cache::increment('public-catalog:version');
        $this->eligibilityService->clearMemoryCache();

        return response()->json([
            'message' => 'Kategori taksit kuralı güncellendi.',
            'data' => [
                'id' => (int) $category->id,
                'installment_allowed' => $category->installment_allowed !== null ? (bool) $category->installment_allowed : null,
                'max_installment' => $category->max_installment !== null ? (int) $category->max_installment : null,
                'installment_note' => $category->installment_note,
                'effective' => $this->eligibilityService->resolveForCategory((int) $category->id),
            ],
        ]);
    }

    /**
     * PUT /api/v1/admin/installments/products/{id}
     */
    public function updateProductRule(Request $request, int $id): JsonResponse
    {
        $product = Product::find($id);
        if (! $product) {
            return response()->json(['message' => __('messages.data_not_found')], 404);
        }

        $data = $request->validate([
            'installment_allowed' => ['nullable', 'boolean'],
            'max_installment' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        if (array_key_exists('installment_allowed', $data) && $data['installment_allowed'] === false) {
            $data['max_installment'] = 1;
        }

        $product->installment_allowed = $data['installment_allowed'] ?? null;
        $product->max_installment = $data['max_installment'] ?? null;
        $product->save();

        return response()->json([
            'message' => 'Ürün taksit kuralı güncellendi.',
            'data' => $this->eligibilityService->resolveForProduct($product),
        ]);
    }
}
