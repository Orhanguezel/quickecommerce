<?php

namespace App\Services\Whatsapp;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\SearchNormalizer;
use Illuminate\Support\Collection;
use Modules\PaymentGateways\app\Models\Currency;

final class WhatsappCatalogReply
{
    private const PRODUCT_REQUEST = '/\b(?:var mi(?:dir)?|bulunur mu|mevcut mu|stokta mi|stokta|stogu|stok durumu|stok|satiyor musunuz|satiyor musun|satiyor mu|alabilir miyim|bulabilir miyim|fiyat(?:i|lari|ini)?(?: nedir)?|ne kadar|kac (?:tl|lira|para)|linkini|linki|link|baglantisini|baglantisi|onerir misiniz|onerir misin|oneri)\b/';
    private const INFO = '/\b(?:(?:ile )?ilgili|hakkinda|konusunda|bilgi(?:si)?|anlatir|anlatabilir)\b/';
    private const DELIVERY = '/\b(?:(?:kac gun(?:de)?|ne zaman) (?:teslim (?:edilir|olur|edersiniz)|gelir|ulasir|elime ulasir|kargoya verilir)|(?:teslimat|teslim|kargo) suresi|teslimat ne kadar surer)\b/';
    private const FIND = '/^(?:(?:lutfen|peki|sen|siz|bana|kendin|kendiniz|magazadan|urunlerden|katalogdan) )*(?:bul|ara|bulur musun(?:uz)?|bulabilir misin(?:iz)?)(?: (?:urunlerden|katalogdan|magazadan))?(?: (?:ben\w* |simdi )?(?:bulama\w*|araya\w*)(?: simdi)?)?$/';
    private const RETRY_REQUEST = '/^(?:(?:lutfen|peki) )?(?:(?:bir )?daha|tekrar|yeniden) (?:bakar|bakabilir|bak|arar|arayabilir|ara|kontrol eder|kontrol edebilir|kontrol et)(?: misin(?:iz)?)?(?: lutfen| rica ederim| gozunu seveyim)?$/';
    private const SHOP_QUESTION = '/\b(?:iade|degisim|cayma|siparisim\w*|odeme|fatura|garanti|kargo (?:ucreti|suresi|takibi|ne zaman)|teslimat|kupon|puan)\b/';
    private const FILLER = '/\b(?:merhaba|selam|lutfen|tesekkurler|acaba|peki|siz(?:de|in)?|elinizde|bana|bu|su|o|bir|mi|mu|miyim|misin(?:iz)?|nedir|urun(?:u|un|unuz)?|atar|gonderir|gonderebilir|paylasir|paylasabilir|verir|verebilir|atabilir|istiyorum|bilgi(?:si)?)\b/';
    private const COMPLEX_QUESTION = '/\b(?:nasil|neden|farki|karsilastir|ise yarar|yan etki|tedavi|iyi mi|etkisi|kullanim|altinda|uzerinde|maksimum|minimum)\b/';

    public function __construct(private SearchNormalizer $search) {}

    /** @return array{query:string, explicit:bool, delivery:bool, find:bool, info:bool, price:bool}|null */
    private function intent(string $message): ?array
    {
        $normalized = $this->search->normalize($message);
        if ($normalized === '' || mb_strlen($message) > 160 || preg_match(self::COMPLEX_QUESTION, $normalized)) {
            return null;
        }
        $subject = preg_replace(self::DELIVERY, ' ', $normalized, -1, $deliveries);
        if (preg_match(self::SHOP_QUESTION, $subject)) {
            return null;
        }
        $find = (bool) preg_match(self::FIND, $normalized);
        $retry = $find || preg_match(self::RETRY_REQUEST, $normalized);
        $info = (bool) preg_match(self::INFO, $subject);
        $explicit = $retry || $info || $deliveries || preg_match(self::PRODUCT_REQUEST, $subject);
        $query = $retry ? '' : $this->terms(preg_replace(self::INFO, ' ', $subject));

        return [
            'query' => $query, 'explicit' => $explicit, 'delivery' => $deliveries > 0,
            'find' => $find, 'info' => $info,
            'price' => (bool) preg_match('/\b(?:fiyat\w*|ne kadar|kac (?:tl|lira|para))\b/', $subject),
        ];
    }

    public function isFollowup(string $message): bool
    {
        $intent = $this->intent($message);

        return $intent && $intent['explicit'] && $intent['query'] === '';
    }

    public function productQueryFromQuestion(string $message): ?string
    {
        $intent = $this->intent($message);

        return $intent && $intent['explicit'] && $this->validQuery($intent['query']) ? $intent['query'] : null;
    }

    /** @return array{text: string, query: ?string, direct?: bool}|null */
    public function answer(string $message, ?string $previousQuery = null): ?array
    {
        $intent = $this->intent($message);
        if (!$intent) {
            return null;
        }
        $explicit = $intent['explicit'];
        $query = $intent['query'];
        if ($explicit && $query === '') {
            if (!$previousQuery) {
                if ($intent['delivery'] && !$intent['price']) {
                    return null;
                }
                return ['text' => 'Hangi ürünü arıyorsunuz? Ürünün adını veya markasını yazabilirsiniz.', 'query' => null];
            }
            $query = $previousQuery;
        }
        $words = explode(' ', $query);
        if (! $this->validQuery($query)
            || (! $explicit && (count($words) === 1 && strlen($query) < 4 || ! preg_match('/^[\pL\pN\s.-]+\??$/u', trim($message))))) {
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

        $direct = !$explicit || $intent['find'] || ($intent['price'] && $intent['query'] !== '') || $intent['delivery'] || $intent['info'] || $products->count() > 1;
        $priceRequested = $intent['price'] || $direct;
        $currency = $priceRequested ? Currency::where('is_default', true)->where('status', true)->value('code') : null;
        $lines = $products->map(function (Product $product) use ($base, $currency, $intent) {
            $name = preg_replace('/\s+/u', ' ', strip_tags($product->name));
            $price = '';
            if ($currency) {
                $prices = $product->variants->map(fn (ProductVariant $variant) => $variant->effectivePrice())->unique();
                $amount = number_format($prices->min(), 2, ',', '.');
                $price = "\nKatalog fiyatı ".$amount.' '.($currency === 'TRY' ? 'TL' : $currency)
                    .($prices->count() > 1 ? '’den başlıyor.' : '.');
            }

            $estimate = $intent['delivery'] ? "\n".$this->deliveryEstimate($product) : '';

            return "{$name}{$price}{$estimate}\n{$base}/tr/urun/".rawurlencode($product->slug);
        });

        $intro = $products->count() === 1
            ? 'Şu ürün stokta.'
            : 'Şu ürünler stokta.';
        if ($query === 'bcaa' && $intent['info']) {
            $intro = "BCAA, lösin, izolösin ve valin içeren bir amino asit grubudur. Protein tozundan farklıdır.\n\n".$intro;
        }
        $delivery = $intent['delivery']
            ? "\n\nTeslim süresi adrese göre değişebilir. Kargo koşulları\n{$base}/tr/kargo-politikasi"
            : '';

        return [
            'text' => $intro."\n\n".$lines->implode("\n\n").($products->count() > 1 ? "\n\nTüm sonuçlar\n{$searchUrl}" : '').$delivery,
            'direct' => $direct,
            'query' => $query,
        ];
    }

    private function deliveryEstimate(Product $product): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $product->delivery_time_text)));
        if ($text !== '' && mb_strlen($text) <= 240 && !preg_match('~https?://|www\.|@|\d{7}~i', $text)) {
            return $text;
        }
        $min = (int) $product->delivery_time_min;
        $max = (int) $product->delivery_time_max;
        if ($min > 0 && $max >= $min) {
            $range = $min === $max ? (string) $min : "$min-$max";
            return "Tahmini teslimat $range gün.";
        }

        return 'Bu ürün için teslim süresi belirtilmemiş.';
    }

    private function terms(string $normalized): string
    {
        $normalized = preg_replace('/\bbcca\b/', 'bcaa', $normalized);
        $normalized = preg_replace('/\b(?:bcaa protein tozu|protein tozu bcaa)\b/', 'bcaa', $normalized);
        $subject = preg_replace([self::PRODUCT_REQUEST, self::FILLER, '/\b(?:ve|ile|da|de|alabilir|miyim)\b/'], ' ', $normalized);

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
            ->limit(40)->get(['id', 'name', 'slug', 'delivery_time_text', 'delivery_time_min', 'delivery_time_max'])
            ->filter(function (Product $product) use ($tokens) {
                $title = $this->search->normalize($product->name.' '.$product->slug);

                return $product->variants->isNotEmpty()
                    && collect($tokens)->every(fn (array $alternatives) => collect($alternatives)
                        ->contains(fn (string $token) => str_contains($title, $token)));
            })
            ->take(3)->values();
    }
}
