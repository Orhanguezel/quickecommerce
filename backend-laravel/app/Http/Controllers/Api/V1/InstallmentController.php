<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Product;
use App\Services\Payment\InstallmentEligibilityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InstallmentController extends Controller
{
    public function __construct(
        private readonly InstallmentEligibilityService $eligibilityService,
    ) {
    }

    /**
     * GET /api/v1/products/{slug}/installments
     * Ürün detay sayfasındaki "Taksit Seçenekleri" sekmesi için uygunluk + gerçek iyzico matrisi.
     */
    public function productInstallments(Request $request, string $slug): JsonResponse
    {
        $product = Product::with('variants')
            ->where('slug', $slug)
            ->whereNull('deleted_at')
            ->first();

        if (! $product) {
            return response()->json(['message' => __('messages.data_not_found')], 404);
        }

        $requestedPrice = $request->query('price');
        $price = is_numeric($requestedPrice) && (float) $requestedPrice > 0
            ? (float) $requestedPrice
            : $this->resolveDefaultProductPrice($product);

        if ($price === null || ! is_finite($price) || $price < 0.01) {
            return response()->json(['message' => 'Ürün fiyatı doğrulanamadı.'], 422);
        }

        $bin = $request->query('bin');
        $eligibility = $this->eligibilityService->resolveForProduct($product);
        $matrix = $this->eligibilityService->fetchIyzicoOptions(
            $price,
            $eligibility['max_installment'],
            is_string($bin) ? $bin : null
        );

        return response()->json([
            'product_id' => $eligibility['product_id'],
            'product_slug' => $product->slug,
            'eligible' => $eligibility['allowed'],
            'max_installment' => $eligibility['max_installment'],
            'enabled_installments' => $eligibility['enabled_installments'],
            'reason' => $eligibility['reason'],
            'source' => $eligibility['source'],
            'source_category_name' => $eligibility['source_category_name'],
            'iyzico' => $matrix,
        ]);
    }

    /**
     * POST /api/v1/checkout/installment-eligibility
     * Sepet / ödeme adımında çok satıcılı ve çok kategorili taksit uygunluğunu yeniden doğrular.
     */
    public function checkoutEligibility(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_ids' => ['required', 'array', 'min:1', 'max:200'],
            'product_ids.*' => ['integer', 'min:1'],
            'total_amount' => ['nullable', 'numeric', 'min:0.01'],
            'bin_number' => ['nullable', 'string', 'max:16'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $validated['product_ids'])));
        $products = Product::whereIn('id', $ids)->whereNull('deleted_at')->get()->keyBy('id');
        $eligibility = $this->eligibilityService->resolveForProducts(
            array_map(fn (int $id) => $products->get($id), $ids)
        );

        $matrix = null;
        if (isset($validated['total_amount']) && (float) $validated['total_amount'] > 0) {
            $matrix = $this->eligibilityService->fetchIyzicoOptions(
                (float) $validated['total_amount'],
                $eligibility['max_installment'],
                $validated['bin_number'] ?? null
            );
        }

        return response()->json([
            'eligible' => $eligibility['allowed'],
            'max_installment' => $eligibility['max_installment'],
            'enabled_installments' => $eligibility['enabled_installments'],
            'restricted_items' => $eligibility['restricted_items'],
            'summary_message' => $eligibility['summary_message'],
            'iyzico' => $matrix,
        ]);
    }

    private function resolveDefaultProductPrice(Product $product): ?float
    {
        $best = null;
        foreach ($product->variants ?? [] as $variant) {
            if ((int) ($variant->status ?? 0) !== 1) {
                continue;
            }
            $special = (float) ($variant->special_price ?? 0);
            $regular = (float) ($variant->price ?? 0);
            $effective = $special > 0 ? $special : $regular;
            if ($effective > 0 && ($best === null || $effective < $best)) {
                $best = $effective;
            }
        }

        return $best;
    }
}
