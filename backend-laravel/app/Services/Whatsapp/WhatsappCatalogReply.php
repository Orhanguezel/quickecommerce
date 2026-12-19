<?php

namespace App\Services\Whatsapp;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\SearchNormalizer;
use Illuminate\Support\Collection;
use Modules\PaymentGateways\app\Models\Currency;

final class WhatsappCatalogReply
{
    private const PRODUCT_REQUEST = '/\b(?:var mi(?:dir)?|bulunur mu|mevcut mu|stokta mi|stokta|stogu|stok|satiyor musunuz|satiyor musun|satiyor mu|alabilir miyim|bulabilir miyim|fiyat(?:i|lari|ini)?(?: nedir)?|ne kadar|kac (?:tl|lira|para)|linkini|linki|link|baglantisini|baglantisi|onerir misiniz|onerir misin|oneri)\b/';
    private const RETRY_REQUEST = '/^(?:(?:lutfen|peki) )?(?:(?:bir )?daha|tekrar|yeniden) (?:bakar|bakabilir|bak|arar|arayabilir|ara|kontrol eder|kontrol edebilir|kontrol et)(?: misin(?:iz)?)?(?: lutfen| rica ederim| gozunu seveyim)?$/';
    private const SHOP_QUESTION = '/\b(?:iade|degisim|cayma|siparisim\w*|odeme|fatura|garanti|kargo (?:ucreti|suresi|takibi|ne zaman)|teslimat|kupon|puan)\b/';
    private const FILLER = '/\b(?:merhaba|selam|lutfen|tesekkurler|acaba|peki|siz(?:de|in)?|elinizde|bana|bu|su|o|bir|mi|mu|miyim|misin(?:iz)?|nedir|urun(?:u|un|unuz)?|atar|gonderir|gonderebilir|paylasir|paylasabilir|verir|verebilir|atabilir|istiyorum|bilgi(?:si)?)\b/';
    private const COMPLEX_QUESTION = '/\b(?:nasil|neden|farki|karsilastir|ise yarar|yan etki|tedavi|iyi mi|etkisi|kullanim|altinda|uzerinde|maksimum|minimum)\b/';

    public function __construct(private SearchNormalizer $search) {}

    public function isFollowup(string $message): bool
    {
        $normalized = $this->search->normalize($message);

        return preg_match(self::RETRY_REQUEST, $normalized) === 1
            || (preg_match(self::PRODUCT_REQUEST, $normalized) === 1 && $this->terms($normalized) === '');
    }

    public function productQueryFromQuestion(string $message): ?string
    {
        $normalized = $this->search->normalize($message);
        if (mb_strlen($message) > 160 || preg_match(self::SHOP_QUESTION, $normalized)
            || preg_match(self::COMPLEX_QUESTION, $normalized) || ! preg_match(self::PRODUCT_REQUEST, $normalized)) {
            return null;
        }
        $query = $this->terms($normalized);

        return $this->validQuery($query) ? $query : null;
    }

    /** @return array{text: string, query: ?string}|null */
    public function answer(string $message, ?string $previousQuery = null): ?array
    {
        $normalized = $this->search->normalize($message);
        if ($normalized === '' || mb_strlen($message) > 160
            || preg_match(self::SHOP_QUESTION, $normalized) || preg_match(self::COMPLEX_QUESTION, $normalized)) {
            return null;
        }

        $retry = preg_match(self::RETRY_REQUEST, $normalized) === 1;
        $explicit = $retry || preg_match(self::PRODUCT_REQUEST, $normalized) === 1;
        $query = $this->terms($normalized);
        if ($retry || ($explicit && $query === '')) {
            if (! $previousQuery) {
                return ['text' => 'Hangi ürünü arıyorsunuz? Ürünün adını veya markasını yazabilirsiniz.', 'query' => null];
            }
            $query = $previousQuery;
        }
        $words = explode(' ', $query);
        if (! $this->validQuery($query)
            || (! $explicit && (count($words) < 2 || ! preg_match('/^[\pL\pN\s.-]+\??$/u', trim($message))))) {
            return null;
        }

        $base = rtrim((string) config('app.frontend_url'), '/');
        if (! in_array(parse_url($base, PHP_URL_SCHEME), ['http', 'https'], true) || ! parse_url($base, PHP_URL_HOST)) {
            return null;
        }

        $products = $this->products($query);
        $searchUrl = $base.'/tr/ara?q='.rawurlencode($query);
        if ($products->isEmpty()) {
            return $explicit ? [
                'text' => "Aradığınız ürün için satışta bir eşleşme bulamadım. Marka, model veya boyut bilgisiyle yeniden arayabilirim.\n\nMağazada ara\n{$searchUrl}",
                'query' => null,
            ] : null;
        }

        $priceRequested = preg_match('/\b(?:fiyat\w*|ne kadar|kac (?:tl|lira|para))\b/', $normalized);
        $currency = $priceRequested ? Currency::where('is_default', true)->where('status', true)->value('code') : null;
        $lines = $products->map(function (Product $product) use ($base, $currency) {
            $name = preg_replace('/\s+/u', ' ', strip_tags($product->name));
            $price = '';
            if ($currency) {
                $prices = $product->variants->map(fn (ProductVariant $variant) => $variant->effectivePrice())->unique();
                $amount = number_format($prices->min(), 2, ',', '.');
                $price = "\nKatalog fiyatı ".$amount.' '.($currency === 'TRY' ? 'TL' : $currency)
                    .($prices->count() > 1 ? '’den başlıyor.' : '.');
            }

            return "{$name}{$price}\n{$base}/tr/urun/".rawurlencode($product->slug);
        });

        $intro = $products->count() === 1
            ? 'Aramanıza uyan bu ürün mağazada satışta görünüyor.'
            : 'Aramanıza uyan ürünler mağazada satışta görünüyor.';

        return [
            'text' => $intro."\n\n".$lines->implode("\n\n").($products->count() > 1 ? "\n\nTüm sonuçlar\n{$searchUrl}" : ''),
            'query' => $query,
        ];
    }

    private function terms(string $normalized): string
    {
        $subject = preg_replace([self::PRODUCT_REQUEST, self::FILLER], ' ', $normalized);

        return trim(preg_replace('/\s+/', ' ', $subject ?? ''));
    }

    private function validQuery(string $query): bool
    {
        return strlen($query) >= 3 && strlen($query) <= 90 && substr_count($query, ' ') < 6;
    }

    /** @return Collection<int, Product> */
    private function products(string $query): Collection
    {
        $tokens = $this->search->expandedTokens($query);
        if ($tokens === []) {
            return collect();
        }

        return $this->search->filterProducts(Product::publiclySellable(), $tokens)
            ->whereNotNull('slug')->where('slug', '<>', '')
            ->with(['variants' => fn ($variants) => $variants->publiclySellable()
                ->select('id', 'product_id', 'price', 'special_price', 'status', 'stock_quantity')])
            ->orderByRaw('CASE WHEN products.search_text LIKE ? THEN 0 WHEN products.search_text LIKE ? THEN 1 ELSE 2 END',
                [$query.'%', '% '.$query.'%'])
            ->orderByDesc('order_count')->orderBy('id')
            ->limit(40)->get(['id', 'name', 'slug'])
            ->filter(function (Product $product) use ($tokens) {
                $title = $this->search->normalize($product->name.' '.$product->slug);

                return $product->variants->isNotEmpty()
                    && collect($tokens)->every(fn (array $alternatives) => collect($alternatives)
                        ->contains(fn (string $token) => str_contains($title, $token)));
            })
            ->take(3)->values();
    }
}
