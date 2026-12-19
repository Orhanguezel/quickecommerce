<?php

namespace App\Http\Resources\Banner;

use App\Actions\ImageModifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BannerPublicResource extends JsonResource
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
            "title" => $translation->isNotEmpty()
                ? $translation->where('key', 'title')->first()?->value
                : $this->title,
            "title_color" => $this->title_color,
            "description" => $translation->isNotEmpty()
                ? $translation->where('key', 'description')->first()?->value
                : $this->description,
            "description_color" => $this->description_color,
            "button_text" => $translation->isNotEmpty()
                ? $translation->where('key', 'button_text')->first()?->value
                : $this->button_text,
            "button_text_color" => $this->button_text_color,
            "button_hover_color" => $this->button_hover_color,
            "background_image" => ImageModifier::generateImageUrl($this->background_image),
            "background_color" => $this->background_color,
            "thumbnail_image" => ImageModifier::generateImageUrl($this->thumbnail_image),
            "mobile_image" => ImageModifier::generateImageUrl($this->mobile_image),
            "button_color" => $this->button_color,
            "redirect_url" => $this->redirect_url,
            "location" => $this->location,
            "type" => $this->type,
            "order" => $this->display_order,
            "desktop_row" => $this->desktop_row,
            "desktop_columns" => $this->desktop_columns,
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
                    "starts_at" => $p->starts_at?->toIso8601String(),
                    "ends_at" => $p->ends_at?->toIso8601String(),
                ])->values()->all()
                : [],
            "status" => $this->status,
        ];
    }
}
