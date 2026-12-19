<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Api\V1\Controller;
use App\Http\Requests\ReviewRequest;
use App\Http\Resources\Com\Pagination\PaginationResource;
use App\Http\Resources\Customer\CustomerReviewResource;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Store;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CustomerReviewManageController extends Controller
{
    public function __construct(protected ReviewService $reviewService)
    {

    }

    public function index(Request $request)
    {
        $filters = [
            "min_rating" => $request->min_rating,
            "max_rating" => $request->min_rating,
            "reviewable_type" => $request->reviewable_type,
            "rating" => $request->rating,
            "status" => $request->status,
            "store_id" => $request->store_id,
            "start_date" => $request->start_date,
            "end_date" => $request->end_date,
            "per_page" => $request->per_page,
        ];
        $reviews = $this->reviewService->getCustomerReviews($filters);
        if (!empty($reviews)) {
            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.data_found'),
                'data' => CustomerReviewResource::collection($reviews),
                'meta' => new PaginationResource($reviews)
            ]);
        } else {
            return response()->json([
                'status' => false,
                'status_code' => 404,
                'message' => __('messages.data_not_found')
            ]);
        }
    }

    public function submitReview(ReviewRequest $request)
    {
        $data = $request->validated();
        $customerId = auth('api_customer')->id();

        return DB::transaction(function () use ($data, $customerId) {
            $order = Order::query()->lockForUpdate()->findOrFail($data['order_id']);
            if ((int) $order->orderMaster?->customer_id !== (int) $customerId) {
                return response()->json(['status' => false, 'message' => 'Sipariş bulunamadı.'], 404);
            }
            if ($order->status !== 'delivered') {
                return response()->json(['status' => false, 'message' => 'Teslim edilen siparişleri değerlendirebilirsiniz.'], 422);
            }
            if ((int) $order->store_id !== (int) $data['store_id']) {
                return response()->json(['status' => false, 'message' => 'Siparişin mağaza bilgisi eşleşmiyor.'], 422);
            }

            $reviewableType = match ($data['reviewable_type']) {
                'delivery_man' => User::class,
                'product' => Product::class,
                'store' => Store::class,
            };
            $target = (int) $data['reviewable_id'];
            $eligible = match ($reviewableType) {
                Product::class => $order->orderDetail()->where('product_id', $target)->exists()
                    && Product::withoutGlobalScope('storeOrderLimit')->whereKey($target)->exists(),
                Store::class => $target === (int) $order->store_id,
                User::class => User::find($target)?->isDeliveryman() ?? false,
            };
            if (! $eligible) {
                return response()->json(['status' => false, 'message' => 'Bu siparişte değerlendirilebilir bir kayıt bulunamadı.'], 422);
            }

            $alreadyReviewed = Review::where('order_id', $order->id)
                ->where('reviewable_id', $target)
                ->where('reviewable_type', $reviewableType)
                ->exists();
            if ($alreadyReviewed) {
                return response()->json(['status' => false, 'message' => 'Bu değerlendirme zaten kaydedildi.'], 422);
            }
            if ($reviewableType === Store::class) {
                unset($data['images']);
            }

            $saved = $this->reviewService->addReview($data);

            return response()->json([
                'status' => $saved,
                'message' => $saved ? 'Değerlendirmeniz kaydedildi.' : 'Değerlendirme kaydedilemedi.',
            ], $saved ? 200 : 500);
        });
    }

    public function react(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'review_id' => 'required|exists:reviews,id',
            'reaction_type' => 'required|in:like,dislike',
        ]);
        if ($validator->fails()) {
            return response()->json($validator->errors());
        }
        $success = $this->reviewService->reaction($request->review_id, $request->reaction_type);
        if ($success) {
            return response()->json([
                'status' => true,
                'status_code' => 200,
                'message' => __('messages.update_success', ['name' => 'Reaction'])
            ]);
        } else {
            return response()->json([
                'status' => false,
                'status_code' => 400,
                'message' => __('messages.update_failed', ['name' => 'Reaction'])
            ]);
        }
    }

}
