<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Store;
use App\Models\Review;
use App\Models\ReviewReaction;
use App\Services\Loyalty\LoyaltyService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class ReviewService
{
    public function __construct(
        protected MediaService $mediaService,
        protected LoyaltyService $loyaltyService
    ) {
    }

    public function getAllReviews($filters)
    {
        $query = Review::with(['customer', 'reviewable', 'store.related_translations']);

        if (isset($filters['customer_name'])) {
            $query->whereHas('customer', function ($customerQuery) use ($filters) {
                $customerQuery->where('first_name', 'like', "%{$filters['customer_name']}%")
                    ->orWhere('last_name', 'like', "%{$filters['customer_name']}%");
            });
        }
        if (isset($filters['reviewable_type'])) {
            if ($filters['reviewable_type'] === 'product') {
                $reviewable_type = 'App\Models\Product';
            } elseif ($filters['reviewable_type'] === 'delivery_man') {
                $reviewable_type = 'App\Models\User';
            } elseif ($filters['reviewable_type'] === 'store') {
                $reviewable_type = Store::class;
            } else {
                $reviewable_type = 'undefined';
            }
            $query->where('reviewable_type', $reviewable_type);
        }

        if (isset($filters['min_rating']) && isset($filters['max_rating'])) {
            $query->whereBetween('rating', [$filters['min_rating'], $filters['max_rating']]);
        }
        if (isset($filters['min_rating'])) {
            $query->where('rating', '>=', $filters['min_rating']);
        }
        if (isset($filters['max_rating'])) {
            $query->where('rating', '<=', $filters['max_rating']);
        }
        if (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }

        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $query->whereBetween('created_at', [$filters['start_date'], $filters['end_date']]);
        }
        return $query->latest()->paginate($filters['per_page'] ?? 10);
    }

    public function addReview($data)
    {
        if (!auth('api_customer')->check()) {
            unauthorized_response();
        }
        // check reviewable type
        if ($data['reviewable_type'] === 'product') {
            $reviewable_type = 'App\Models\Product';
        } elseif ($data['reviewable_type'] === 'delivery_man') {
            $reviewable_type = 'App\Models\User';
        } elseif ($data['reviewable_type'] === 'store') {
            $reviewable_type = Store::class;
        } else {
            $reviewable_type = 'undefined';
        }
        // create review
        if (!empty($data)) {
            $customerId = auth('api_customer')->user()->id;

            // Yuklenen yorum gorsellerini media'ya kaydet, ID'leri virgulle birlestir
            $imageIds = [];
            $files = $data['images'] ?? null;
            if (is_array($files)) {
                foreach ($files as $file) {
                    if ($file instanceof UploadedFile) {
                        // NOT: medya URL helper'i (com_get_attachment_by_id) tum gorselleri
                        // 'default' klasorunde varsayar; bu yuzden review gorselleri de
                        // 'default' altina kaydedilir (usage_type='review' ile etiketlenir).
                        $media = $this->mediaService->store_uploaded_image(
                            $file,
                            $customerId,
                            Customer::class,
                            'default',
                            'review'
                        );
                        if ($media) {
                            $imageIds[] = $media->id;
                        }
                    }
                }
            }

            $review = Review::create([
                "order_id" => $data['order_id'],
                "store_id" => $data['store_id'],
                "reviewable_id" => $data['reviewable_id'],
                "reviewable_type" => $reviewable_type,
                "customer_id" => $customerId,
                "review" => $data['review'],
                "images" => !empty($imageIds) ? implode(',', $imageIds) : null,
                "rating" => $data['rating'],
            ]);
            if ($review) {
                return true;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    public function getCustomerReviews($filters)
    {
        if (!auth('api_customer')->check()) {
            unauthorized_response();
        }

        $query = Review::with(['reviewable', 'store'])->where('customer_id', auth('api_customer')->user()->id);

        if (isset($filters['min_rating']) && isset($filters['max_rating'])) {
            $query->whereBetween('rating', [$filters['min_rating'], $filters['max_rating']]);
        } elseif (isset($filters['min_rating'])) {
            $query->where('rating', '>=', $filters['min_rating']);
        } elseif (isset($filters['max_rating'])) {
            $query->where('rating', '<=', $filters['max_rating']);
        } elseif (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }
        if (isset($filters['reviewable_type'])) {
            if ($filters['reviewable_type'] === 'product') {
                $reviewable_type = 'App\Models\Product';
            } elseif ($filters['reviewable_type'] === 'delivery_man') {
                $reviewable_type = 'App\Models\User';
            } elseif ($filters['reviewable_type'] === 'store') {
                $reviewable_type = Store::class;
            } else {
                $reviewable_type = 'undefined';
            }
            $query->where('reviewable_type', $reviewable_type);
        }
        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $query->whereBetween('created_at', [$filters['start_date'], $filters['end_date']]);
        }
        return $query->latest()->paginate($filters['per_page'] ?? 10);
    }

    public function getSellerReviews($filters, $sellerId)
    {
        if (!auth('api')->check()) {
            unauthorized_response();
        }
        $seller_stores = Store::where('store_seller_id', $sellerId)->pluck('id');

        $query = Review::where('reviewable_type',Product::class)->with(['reviewable', 'store', 'customer'])->whereIn('store_id', $seller_stores->toArray());

        if (isset($filters['min_rating']) && isset($filters['max_rating'])) {
            $query->whereBetween('rating', [$filters['min_rating'], $filters['max_rating']]);
        } elseif (isset($filters['min_rating'])) {
            $query->where('rating', '>=', $filters['min_rating']);
        } elseif (isset($filters['max_rating'])) {
            $query->where('rating', '<=', $filters['max_rating']);
        } elseif (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $query->whereBetween('created_at', [$filters['start_date'], $filters['end_date']]);
        }
        return $query->latest()->paginate($filters['per_page'] ?? 10);
    }

    public function getDeliverymanReviews($filters, $deliverymanId)
    {
        if (!auth('api')->check()) {
            unauthorized_response();
        }

        $query = Review::with(['reviewable', 'store', 'customer'])
            ->where('reviewable_type', 'App\Models\User')
            ->whereIn('reviewable_id', $deliverymanId);

        if (isset($filters['min_rating']) && isset($filters['max_rating'])) {
            $query->whereBetween('rating', [$filters['min_rating'], $filters['max_rating']]);
        } elseif (isset($filters['min_rating'])) {
            $query->where('rating', '>=', $filters['min_rating']);
        } elseif (isset($filters['max_rating'])) {
            $query->where('rating', '<=', $filters['max_rating']);
        } elseif (isset($filters['rating'])) {
            $query->where('rating', $filters['rating']);
        }
        if (isset($filters['store_id'])) {
            $query->where('store_id', $filters['store_id']);
        }
        if (isset($filters['reviewable_type'])) {
            if ($filters['reviewable_type'] === 'product') {
                $reviewable_type = 'App\Models\Product';
            } elseif ($filters['reviewable_type'] === 'delivery_man') {
                $reviewable_type = 'App\Models\User';
            } else {
                $reviewable_type = 'undefined';
            }
            $query->where('reviewable_type', $reviewable_type);
        }
        if (isset($filters['start_date']) && isset($filters['end_date'])) {
            $query->whereBetween('created_at', [$filters['start_date'], $filters['end_date']]);
        }
        return $query->where('status', 'approved')->latest()->paginate($filters['per_page'] ?? 10);
    }

    public function reaction($reviewId, $reactionType)
    {
        $userId = auth('api_customer')->user()->id;
        $review = Review::findOrFail($reviewId);

        // Fetch existing reaction if any
        $existingReaction = ReviewReaction::where('review_id', $reviewId)
            ->where('user_id', $userId)
            ->first();

        if ($existingReaction) {
            if ($existingReaction->reaction_type === $reactionType) {
                // Remove reaction and decrement count
                $existingReaction->delete();
                $review->decrement("{$reactionType}_count");

                return true;
            } else {
                // Switch reaction type (like <-> dislike)
                $oldReactionType = $existingReaction->reaction_type;
                $existingReaction->update(['reaction_type' => $reactionType]);

                // Update counts
                $review->increment("{$reactionType}_count");
                $review->decrement("{$oldReactionType}_count");

                return true;
            }
        }

        // New reaction - add to database and increment count
        ReviewReaction::create([
            'review_id' => $reviewId,
            'user_id' => $userId,
            'reaction_type' => $reactionType,
        ]);

        $review->increment("{$reactionType}_count");
        return true;
    }

    public function bulkApprove(array $ids)
    {
        if (empty($ids)) {
            return false;
        }

        // Toplu update model olaylarini tetiklemez; onaylanacak kayitlari
        // ONCE cekip sadakat puanini sonra elle yaziyoruz.
        $approved = Review::whereIn('id', $ids)->where('status', 'pending')->get();

        if ($approved->isEmpty()) {
            return false;
        }

        Review::whereIn('id', $approved->pluck('id'))->update(['status' => 'approved']);

        foreach ($approved as $review) {
            try {
                $this->loyaltyService->awardForApprovedReview($review);
            } catch (\Throwable $e) {
                // Puan yazilamamasi onay islemini bozmasin.
                Log::error('[loyalty] yorum bonusu yazilamadi', [
                    'review_id' => $review->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return true;
    }

    public function bulkReject(array $ids)
    {
        if (!empty($ids)) {
            $reviews = Review::whereIn('id', $ids)
                ->where('status', 'pending')
                ->where('status', '!=', 'approved')
                ->update(['status' => 'rejected']);
            return $reviews > 0;
        } else {
            return false;
        }
    }

    public function bulkDelete(array $ids)
    {
        if (!empty($ids)) {
            $reviews = Review::whereIn('id', $ids)
                ->delete();
            return $reviews > 0;
        } else {
            return false;
        }
    }
}



