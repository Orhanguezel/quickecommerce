<?php

namespace App\Services\Payment;

use App\Models\OrderMaster;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Services\IyzicoService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class InstallmentEligibilityService
{
    public const DEFAULT_MAX_INSTALLMENT = 12;

    /** @var array<int, ProductCategory|null> */
    private array $categoryCache = [];

    public function __construct(
        private readonly IyzicoService $iyzicoService,
    ) {
    }

    public function clearMemoryCache(): void
    {
        $this->categoryCache = [];
    }

    /**
     * Bir kategori için üst kategori zincirini (döngü korumalı) izleyerek etkin taksit kuralını çözer.
     *
     * @return array{
     *   allowed: bool,
     *   max_installment: int,
     *   reason: ?string,
     *   source_category_id: ?int,
     *   source_category_name: ?string,
     *   inherited: bool
     * }
     */
    public function resolveForCategory(?int $categoryId): array
    {
        if (! $categoryId || $categoryId <= 0) {
            return [
                'allowed' => true,
                'max_installment' => self::DEFAULT_MAX_INSTALLMENT,
                'reason' => null,
                'source_category_id' => null,
                'source_category_name' => null,
                'inherited' => false,
            ];
        }

        $chain = $this->ancestorChain($categoryId);
        $allowed = true;
        $maxInstallment = self::DEFAULT_MAX_INSTALLMENT;
        $reason = null;
        $sourceId = null;
        $sourceName = null;

        // Kökten yaprağa doğru kural değerlendirmesi: herhangi bir üst kategorideki
        // yasak (installment_allowed = false) alt kategoride aşılamaz; daha dar üst sınır korunur.
        foreach (array_reverse($chain) as $index => $cat) {
            $ownAllowed = $cat->installment_allowed;
            $ownMax = $cat->max_installment !== null ? (int) $cat->max_installment : null;
            $ownNote = is_string($cat->installment_note) && trim($cat->installment_note) !== ''
                ? trim($cat->installment_note)
                : null;

            if ($ownAllowed === false || $ownAllowed === 0 || ($ownMax !== null && $ownMax <= 1)) {
                $allowed = false;
                $maxInstallment = 1;
                $reason = $ownNote ?? "{$cat->category_name} kategorisi taksite kapalıdır.";
                $sourceId = (int) $cat->id;
                $sourceName = (string) $cat->category_name;
                break;
            }

            if ($ownMax !== null && $ownMax >= 2 && $ownMax < $maxInstallment) {
                $maxInstallment = $ownMax;
                $reason = $ownNote ?? $reason;
                $sourceId = (int) $cat->id;
                $sourceName = (string) $cat->category_name;
            } elseif ($ownAllowed !== null && $sourceId === null) {
                $sourceId = (int) $cat->id;
                $sourceName = (string) $cat->category_name;
                $reason = $ownNote ?? $reason;
            }
        }

        return [
            'allowed' => $allowed && $maxInstallment >= 2,
            'max_installment' => $allowed ? max(1, min(self::DEFAULT_MAX_INSTALLMENT, $maxInstallment)) : 1,
            'reason' => $reason,
            'source_category_id' => $sourceId,
            'source_category_name' => $sourceName,
            'inherited' => $sourceId !== null && $sourceId !== $categoryId,
        ];
    }

    /**
     * Bir ürün için kategori kuralı + ürün bazlı kısıt/istisnayı birleştirir.
     * Kategori mevzuat/politika gereği yasaklıysa ürün ayarı bu yasağı aşamaz.
     *
     * @return array{
     *   product_id: int,
     *   product_name: string,
     *   category_id: ?int,
     *   allowed: bool,
     *   max_installment: int,
     *   enabled_installments: array<int, int>,
     *   reason: ?string,
     *   source: string,
     *   source_category_name: ?string
     * }
     */
    public function resolveForProduct(Product $product): array
    {
        $categoryRule = $this->resolveForCategory($product->category_id ? (int) $product->category_id : null);

        $allowed = $categoryRule['allowed'];
        $max = $categoryRule['max_installment'];
        $reason = $categoryRule['reason'];
        $source = $categoryRule['source_category_id'] ? 'category' : 'default';

        $prodAllowed = $product->installment_allowed;
        $prodMax = $product->max_installment !== null ? (int) $product->max_installment : null;

        if ($prodAllowed === false || $prodAllowed === 0 || ($prodMax !== null && $prodMax <= 1)) {
            $allowed = false;
            $max = 1;
            $reason = 'Bu ürün yalnızca tek çekim ile satılmaktadır.';
            $source = 'product';
        } elseif ($allowed && $prodMax !== null && $prodMax >= 2 && $prodMax < $max) {
            $max = $prodMax;
            $source = 'product';
        }

        $effectiveMax = $allowed ? max(1, min(self::DEFAULT_MAX_INSTALLMENT, $max)) : 1;

        return [
            'product_id' => (int) $product->id,
            'product_name' => (string) $product->name,
            'category_id' => $product->category_id ? (int) $product->category_id : null,
            'allowed' => $allowed && $effectiveMax >= 2,
            'max_installment' => $effectiveMax,
            'enabled_installments' => range(1, $effectiveMax),
            'reason' => $reason,
            'source' => $source,
            'source_category_name' => $categoryRule['source_category_name'],
        ];
    }

    /**
     * Çok ürünlü / çok satıcılı sepet için en sıkı taksit kesişimini hesaplar.
     *
     * @param  iterable<int, Product|null>  $products
     * @return array{
     *   allowed: bool,
     *   max_installment: int,
     *   enabled_installments: array<int, int>,
     *   restricted_items: array<int, array{product_id: int, product_name: string, category_name: ?string, reason: string}>,
     *   summary_message: string
     * }
     */
    public function resolveForProducts(iterable $products): array
    {
        $max = self::DEFAULT_MAX_INSTALLMENT;
        $allowed = true;
        $restricted = [];
        $count = 0;

        foreach ($products as $product) {
            if (! $product instanceof Product) {
                // A missing or no-longer-visible product must not relax a mixed basket's limit.
                return [
                    'allowed' => false,
                    'max_installment' => 1,
                    'enabled_installments' => [1],
                    'restricted_items' => $restricted,
                    'summary_message' => 'Tüm ürünlerin taksit uygunluğu doğrulanamadığı için yalnızca tek çekim yapılabilir.',
                ];
            }
            $count++;
            $rule = $this->resolveForProduct($product);
            if (! $rule['allowed'] || $rule['max_installment'] <= 1) {
                $allowed = false;
                $max = 1;
                $restricted[] = [
                    'product_id' => $rule['product_id'],
                    'product_name' => $rule['product_name'],
                    'category_name' => $rule['source_category_name'],
                    'reason' => $rule['reason'] ?? 'Bu ürün taksite uygun değildir.',
                ];
            } else {
                $max = min($max, $rule['max_installment']);
            }
        }

        if ($count === 0) {
            return [
                'allowed' => false,
                'max_installment' => 1,
                'enabled_installments' => [1],
                'restricted_items' => [],
                'summary_message' => 'Sepet boş olduğu için taksit hesaplanamadı.',
            ];
        }

        $effectiveMax = $allowed ? max(1, min(self::DEFAULT_MAX_INSTALLMENT, $max)) : 1;
        $summary = $allowed && $effectiveMax >= 2
            ? "Sepetinizdeki ürünler iyzico üzerinden en fazla {$effectiveMax} taksite kadar uygundur (banka/kart anlaşmasına bağlıdır)."
            : sprintf(
                'Sepetinizdeki taksite kapalı ürün (%s) nedeniyle bu sipariş yalnızca tek çekim ile ödenebilir.',
                $restricted[0]['product_name'] ?? 'kısıtlı ürün'
            );

        return [
            'allowed' => $allowed && $effectiveMax >= 2,
            'max_installment' => $effectiveMax,
            'enabled_installments' => range(1, $effectiveMax),
            'restricted_items' => $restricted,
            'summary_message' => $summary,
        ];
    }

    public function resolveForOrderMaster(OrderMaster $orderMaster): array
    {
        $orderMaster->loadMissing(['orders.orderDetail.product']);
        $products = [];
        foreach ($orderMaster->orders as $order) {
            foreach ($order->orderDetail as $detail) {
                $products[] = $detail->product;
            }
        }

        return $this->resolveForProducts($products);
    }

    /**
     * iyzico'dan gerçek taksit matrisini çeker ve izin verilen max_installment üst sınırıyla filtreler.
     * Sağlayıcı yalnızca tek çekim dönüyorsa veya hata verirse asla yapay taksit üretmez.
     *
     * @return array{
     *   provider: string,
     *   provider_available: bool,
     *   provider_supports_installments: bool,
     *   price: float,
     *   max_installment: int,
     *   card_families: array<int, array<string, mixed>>,
     *   notice: ?string
     * }
     */
    public function fetchIyzicoOptions(float $price, int $maxInstallment, ?string $binNumber = null): array
    {
        $cleanPrice = round(max(0.01, $price), 2);
        $cappedMax = max(1, min(self::DEFAULT_MAX_INSTALLMENT, $maxInstallment));
        $cleanBin = $binNumber !== null ? substr(preg_replace('/\D/', '', $binNumber) ?? '', 0, 6) : '';
        if (strlen($cleanBin) < 6) {
            $cleanBin = '';
        }

        if ($cappedMax <= 1) {
            return [
                'provider' => 'iyzico',
                'provider_available' => true,
                'provider_supports_installments' => false,
                'price' => $cleanPrice,
                'max_installment' => 1,
                'card_families' => [],
                'notice' => 'Bu ürün veya sepet yalnızca tek çekim ile ödenebilir.',
            ];
        }

        $cacheKey = sprintf('iyzico_inst_v1:%s:%s', number_format($cleanPrice, 2, '.', ''), $cleanBin ?: 'all');

        try {
            $rawFamilies = Cache::remember($cacheKey, now()->addMinutes(60), function () use ($cleanPrice, $cleanBin): array {
                $response = $this->iyzicoService->retrieveInstallmentInfo(
                    number_format($cleanPrice, 2, '.', ''),
                    $cleanBin !== '' ? $cleanBin : null
                );

                if ($response->getStatus() !== 'success') {
                    throw new \RuntimeException((string) ($response->getErrorMessage() ?: 'iyzico taksit sorgusu başarısız.'));
                }

                $families = [];
                foreach ((array) $response->getInstallmentDetails() as $detail) {
                    $options = [];
                    foreach ((array) $detail->getInstallmentPrices() as $opt) {
                        $num = (int) $opt->getInstallmentNumber();
                        if ($num < 1) {
                            continue;
                        }
                        $total = round((float) $opt->getTotalPrice(), 2);
                        $monthly = round((float) $opt->getInstallmentPrice(), 2);
                        $fee = max(0.0, round($total - $cleanPrice, 2));
                        $options[] = [
                            'installment_number' => $num,
                            'monthly_price' => $monthly,
                            'total_price' => $total,
                            'fee_amount' => $fee,
                            'fee_rate' => $cleanPrice > 0 ? round(($fee / $cleanPrice) * 100, 2) : 0.0,
                        ];
                    }
                    usort($options, fn ($a, $b) => $a['installment_number'] <=> $b['installment_number']);
                    $families[] = [
                        'card_family' => (string) $detail->getCardFamilyName(),
                        'bank_name' => (string) $detail->getBankName(),
                        'card_type' => (string) $detail->getCardType(),
                        'card_association' => (string) $detail->getCardAssociation(),
                        'commercial' => (bool) $detail->getCommercial(),
                        'options' => $options,
                    ];
                }

                return $families;
            });
        } catch (\Throwable $e) {
            Log::warning('Iyzico installment matrix unavailable', [
                'price' => $cleanPrice,
                'bin' => $cleanBin ?: null,
                'error' => $e->getMessage(),
            ]);

            return [
                'provider' => 'iyzico',
                'provider_available' => false,
                'provider_supports_installments' => false,
                'price' => $cleanPrice,
                'max_installment' => $cappedMax,
                'card_families' => [],
                'notice' => 'Taksit oranları şu anda ödeme sağlayıcısından alınamıyor; güncel seçenekler ödeme adımında gösterilir.',
            ];
        }

        $filtered = [];
        $hasMultiInstallment = false;
        foreach ($rawFamilies as $family) {
            $opts = array_values(array_filter(
                $family['options'],
                fn (array $opt) => $opt['installment_number'] <= $cappedMax
            ));
            foreach ($opts as $opt) {
                if ($opt['installment_number'] >= 2) {
                    $hasMultiInstallment = true;
                }
            }
            if (! empty($opts)) {
                $family['options'] = $opts;
                $filtered[] = $family;
            }
        }

        return [
            'provider' => 'iyzico',
            'provider_available' => true,
            'provider_supports_installments' => $hasMultiInstallment,
            'price' => $cleanPrice,
            'max_installment' => $hasMultiInstallment ? $cappedMax : 1,
            'card_families' => $filtered,
            'notice' => $hasMultiInstallment
                ? null
                : 'iyzico üye iş yeri hesabında bu tutar/kart için şu an yalnızca tek çekim tanımlıdır.',
        ];
    }

    /**
     * @return array<int, ProductCategory>
     */
    private function ancestorChain(int $categoryId): array
    {
        $chain = [];
        $visited = [];
        $currentId = $categoryId;

        while ($currentId > 0 && ! isset($visited[$currentId]) && count($chain) < 16) {
            $visited[$currentId] = true;
            if (! array_key_exists($currentId, $this->categoryCache)) {
                $this->categoryCache[$currentId] = ProductCategory::select(
                    'id',
                    'parent_id',
                    'category_name',
                    'category_slug',
                    'installment_allowed',
                    'max_installment',
                    'installment_note'
                )->find($currentId);
            }
            $cat = $this->categoryCache[$currentId];
            if (! $cat) {
                break;
            }
            $chain[] = $cat;
            $currentId = $cat->parent_id ? (int) $cat->parent_id : 0;
        }

        return $chain;
    }
}
