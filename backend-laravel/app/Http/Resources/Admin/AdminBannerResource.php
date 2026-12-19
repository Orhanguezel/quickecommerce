<?php

namespace App\Http\Resources\Admin;

use App\Actions\ImageModifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminBannerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {

        // Get the requested language from the query parameter
        $language = $request->input('language', 'en');
        // Get the translation for the requested language
        $translation = $this->related_translations->where('language', $language);
        return [
            'id' => $this->id,
            'theme_name' => $this->theme_name,
            "title" => $translation->isNotEmpty()
                ? $translation->where('key', 'title')->first()?->value
                : $this->title,
            "background_image_url" => ImageModifier::generateImageUrl($this->background_image),
            "thumbnail_image_url" => ImageModifier::generateImageUrl($this->thumbnail_image),
            "button_text" => $translation->isNotEmpty()
                ? $translation->where('key', 'button_text')->first()?->value
                : $this->button_text,
            "type" => $this->type,
            "order" => $this->display_order,
            "desktop_row" => $this->desktop_row,
            "desktop_columns" => $this->desktop_columns,
            "mobile_image_url" => ImageModifier::generateImageUrl($this->mobile_image),
            "starts_at" => $this->starts_at?->toIso8601String(),
            "ends_at" => $this->ends_at?->toIso8601String(),
            "target_audience" => $this->target_audience ?? "all",
            "device_visibility" => $this->device_visibility ?? "all",
            "campaign_type" => $this->campaign_type,
            "campaign_id" => $this->campaign_id,
            "placements" => $this->relationLoaded("placements")
                ? $this->placements->map(fn ($p) => [
                    "id" => $p->id,
                    "slot_key" => $p->slot_key,
                    "sort_order" => $p->sort_order,
                    "columns" => $p->columns,
                    "device_visibility" => $p->device_visibility,
                    "target_audience" => $p->target_audience,
                    "status" => $p->status,
                ])->values()->all()
                : [],
            "status" => $this->status,
        ];
    }
}
