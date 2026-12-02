<?php

namespace App\Http\Resources\Customer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerReviewResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            "id" => $this->id,
            "reviewable_type" => $this->reviewable_type,
            "review" => $this->review,
            "images" => $this->images
                ? array_values(array_filter(array_map(
                    fn ($id) => com_option_get_id_wise_url(trim($id)),
                    explode(',', $this->images)
                )))
                : [],
            "rating" => $this->rating,
            "status" => $this->status,
            "like_count" => $this->like_count,
            "dislike_count" => $this->dislike_count,
            "reviewed" => $this->reviewable ?
                ($this->reviewable_type == 'App\Models\User' ?
                    $this->reviewable->first_name . ' ' . $this->reviewable->last_name :
                    ($this->reviewable_type == 'App\Models\Product' || $this->reviewable_type == 'App\Models\Store' ?
                        $this->reviewable->name : null)) : null,
            "product_slug" => ($this->reviewable && $this->reviewable_type == 'App\Models\Product')
                ? ($this->reviewable->slug ?? null) : null,
            "product_image" => ($this->reviewable && $this->reviewable_type == 'App\Models\Product')
                ? com_option_get_id_wise_url($this->reviewable->image) : null,
            "store" => $this->store->name ?? null,
            "reviewed_at" => $this->created_at ? $this->created_at->toDateString() : null,
        ];
    }
}
