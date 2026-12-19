<?php

namespace App\Http\Resources;

use App\Actions\ImageModifier;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Request;

class ProductChildCategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array
     */

    public function toArray($request)
    {
        $language = $request->language;
        $locales = $this->translations->where('language', $language)->keyBy('key')->toArray();
        return [
            'id' => $this->id,
            'value' => $this->id,
            'label' => $locales['category_name']['value'] ?? $this->category_name,
            'category_name' => $locales['category_name']['value'] ?? $this->category_name,
            'parent_id' => $this->parent_id,
            'children' => ProductChildCategoryResource::collection($this->childrenRecursive)->resolve($request),
            'category_slug' => $locales['category_slug']['value'] ?? $this->category_slug,
            'category_banner' => $this->category_banner,
            // Legacy banners can contain a CSS color. Only media IDs and URLs resolve to images.
            'category_banner_url' => $this->bannerUrl($this->category_banner),
            'category_thumb' => $this->category_thumb,
            'category_thumb_url' => ImageModifier::generateImageUrl($this->category_thumb),
            'meta_title' => $locales['meta_title']['value'] ?? $this->meta_title,
            'meta_description' => $locales['meta_description']['value'] ?? $this->meta_description,
            'category_name_paths' => $this->category_name_paths,
            'parent_path' => $this->parent_path,
            'display_order' => $this->display_order,
            'product_count' => (int) ($this->products_count ?? 0),
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function bannerUrl(?string $value): ?string
    {
        if (empty($value)) {
            return null;
        }
        if (!ctype_digit($value) && !str_starts_with($value, 'https://') && !str_starts_with($value, 'http://')) {
            return '';
        }

        return ImageModifier::generateImageUrl($value);
    }
}
