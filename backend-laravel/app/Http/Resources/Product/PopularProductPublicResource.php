<?php

namespace App\Http\Resources\Product;

use App\Actions\ImageModifier;
use App\Http\Resources\Store\StoreDetailsForOrderResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class  PopularProductPublicResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $displayVariant = $this->displayVariant();
        $price = (float) optional($displayVariant)->price;
        $specialPrice = (float) optional($displayVariant)->special_price;
        // Get the requested language from the query parameter
        $language = $request->input('language', 'en');
        // Get the translation for the requested language
        $translation = $this->related_translations->where('language', $language);
        return [
            'id' => $this->id,
            'store' => new StoreDetailsForOrderResource($this->whenLoaded('store')),
            'store_id' => $this->store->id ?? null,
            'name' => !empty($translation) && $translation->where('key', 'name')->first()
                ? $translation->where('key', 'name')->first()->value
                : $this->name, // If language is empty or not provided attribute
            'slug' => $this->slug,
            'description' => !empty($translation) && $translation->where('key', 'description')->first()
                ? $translation->where('key', 'description')->first()->value
                : $this->description, // If language is empty or not provided attribute
            'image' => $this->image,
            'image_url' => ImageModifier::generateImageUrl($this->image),
            'views' => $this->views,
            'stock' => $this->totalStock(),
            'is_preorder' => (bool)$this->is_preorder,
            'stock_is_exact' => (bool)$this->stock_is_exact,
            'price' => optional($displayVariant)->price,
            'special_price' => optional($displayVariant)->special_price,
            'singleVariant' => $this->variants->count() === 1 ? [$this->variants->first()] : [],
            'default_variant_id' => optional($displayVariant)->id,
            'discount_percentage' => $price > 0 && $specialPrice > 0 && $specialPrice < $price
                ? round((($price - $specialPrice) / $price) * 100, 2)
                : 0,
            'wishlist' => auth('api_customer')->check() ? $this->wishlist : false, // Check if the customer is logged in,
            'rating' => number_format((float)$this->rating, 2, '.', ''),
            'review_count' => $this->review_count,
            'flash_sale' => $this->isInFlashDeal(),
            'brand_name' => $this->whenLoaded('brand', fn() => $this->brand?->brand_name),
            'store_name' => $this->whenLoaded('store', fn() => $this->store?->name),
            'free_shipping' => (bool) ($this->free_shipping ?? false),
            'delivery_time_text' => $this->delivery_time_text ?: null,
            'variant_count' => $this->variants->count(),
        ];
    }
}
