<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Controller;
use App\Http\Requests\AdminBannerRequest;
use App\Http\Resources\Admin\AdminBannerDetailsResource;
use App\Http\Resources\Admin\AdminBannerResource;
use App\Http\Resources\Com\Pagination\PaginationResource;
use App\Interfaces\BannerInterface;
use Illuminate\Http\Request;

class AdminBannerManageController extends Controller
{
    public function __construct(protected BannerInterface $bannerRepo)
    {

    }

    public function listBanners(Request $request)
    {
        $banner = $this->bannerRepo->getPaginatedBanner(
            $request->per_page ?? 10,
            $request->page ?? 1,
            $request->language ?? 'en',
            $request->search ?? "",
            $request->sortField ?? 'id',
            $request->sort ?? 'asc',
            []
        );
        return response()->json([
            'data' => AdminBannerResource::collection($banner),
            'meta' => new PaginationResource($banner)
        ]);
    }

    public function createBanner(AdminBannerRequest $request)
    {
        $banner = $this->bannerRepo->store($request->all());
        createOrUpdateTranslation($request, $banner, 'App\Models\Banner', $this->bannerRepo->translationKeys());
        if ($banner) {
            return $this->success(__('messages.save_success', ['name' => 'Banner']));
        } else {
            return $this->failed(__('messages.save_failed', ['name' => 'Banner']));
        }
    }

    public function updateBanner(AdminBannerRequest $request)
    {
        $banner = $this->bannerRepo->update($request->all());
        createOrUpdateTranslation($request, $banner, 'App\Models\Banner', $this->bannerRepo->translationKeys());
        if ($banner) {
            return $this->success(translate('messages.update_success', ['name' => 'Banner']));
        } else {
            return $this->failed(translate('messages.update_failed', ['name' => 'Banner']));
        }
    }

    public function changeBannerStatus(Request $request)
    {
        $success = $this->bannerRepo->changeStatus($request->id);
        if ($success) {
            return response()->json([
                'message' => __('messages.update_success', ['name' => 'Banner status']),
            ], 200);
        } else {
            return response()->json([
                'message' => __('messages.update_failed', ['name' => 'Banner status']),
            ], 500);
        }
    }

    public function getBannerById(Request $request)
    {
        $banner = $this->bannerRepo->getBannerById($request->id);
        return response()->json(new AdminBannerDetailsResource($banner));
    }

    public function deleteBanner($id)
    {
        $this->bannerRepo->delete($id);
        return $this->success(translate('messages.delete_success', ['name' => 'Banner']));
    }

    public function slots(Request $request)
    {
        $days = max(1, min(90, (int) $request->input('days', 30)));
        $since = now()->subDays($days);

        $placements = \App\Models\BannerPlacement::with(['banner:id,title,thumbnail_image,mobile_image,background_color,redirect_url,status,starts_at,ends_at,target_audience,device_visibility,theme_name'])
            ->orderBy('slot_key')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $rawStats = \Illuminate\Support\Facades\DB::table('funnel_events')
            ->selectRaw("block_type as slot_key, JSON_UNQUOTE(JSON_EXTRACT(meta, '$.banner_id')) as banner_id, event, COUNT(*) as cnt")
            ->whereIn('event', ['banner_impression', 'banner_click'])
            ->where('occurred_at', '>=', $since)
            ->whereNotNull('block_type')
            ->groupBy('block_type', \Illuminate\Support\Facades\DB::raw("JSON_UNQUOTE(JSON_EXTRACT(meta, '$.banner_id'))"), 'event')
            ->get();

        $slotStats = [];
        $bannerSlotStats = [];
        foreach ($rawStats as $row) {
            $slot = (string) $row->slot_key;
            $slotStats[$slot] ??= ['impressions' => 0, 'clicks' => 0];
            if ($row->event === 'banner_impression') {
                $slotStats[$slot]['impressions'] += (int) $row->cnt;
            } elseif ($row->event === 'banner_click') {
                $slotStats[$slot]['clicks'] += (int) $row->cnt;
            }
            $bid = is_numeric($row->banner_id) ? (string) ((int) $row->banner_id) : null;
            if ($bid !== null) {
                $k = $slot . ':' . $bid;
                $bannerSlotStats[$k] ??= ['impressions' => 0, 'clicks' => 0];
                if ($row->event === 'banner_impression') {
                    $bannerSlotStats[$k]['impressions'] += (int) $row->cnt;
                } elseif ($row->event === 'banner_click') {
                    $bannerSlotStats[$k]['clicks'] += (int) $row->cnt;
                }
            }
        }

        $grouped = [];
        foreach (\App\Support\BannerSlotRegistry::keys() as $key) {
            $grouped[$key] = [];
        }

        foreach ($placements as $p) {
            if (!$p->banner || !isset($grouped[$p->slot_key])) {
                continue;
            }
            $st = $bannerSlotStats[$p->slot_key . ':' . $p->banner_id] ?? ['impressions' => 0, 'clicks' => 0];
            $ctr = $st['impressions'] > 0 ? round(($st['clicks'] / $st['impressions']) * 100, 2) : 0.0;
            $grouped[$p->slot_key][] = [
                'placement_id' => $p->id,
                'banner_id' => $p->banner_id,
                'title' => $p->banner->title,
                'thumbnail_image_url' => \App\Actions\ImageModifier::generateImageUrl($p->banner->thumbnail_image),
                'mobile_image_url' => \App\Actions\ImageModifier::generateImageUrl($p->banner->mobile_image),
                'background_color' => $p->banner->background_color,
                'redirect_url' => $p->banner->redirect_url,
                'theme_name' => $p->banner->theme_name,
                'slot_key' => $p->slot_key,
                'sort_order' => $p->sort_order,
                'columns' => $p->columns,
                'device_visibility' => $p->device_visibility,
                'target_audience' => $p->target_audience,
                'status' => $p->status,
                'banner_status' => $p->banner->status,
                'starts_at' => ($p->starts_at ?? $p->banner->starts_at)?->toIso8601String(),
                'ends_at' => ($p->ends_at ?? $p->banner->ends_at)?->toIso8601String(),
                'impressions' => $st['impressions'],
                'clicks' => $st['clicks'],
                'ctr' => $ctr,
            ];
        }

        $slots = array_map(function (array $slot) use ($slotStats, $grouped) {
            $st = $slotStats[$slot['key']] ?? ['impressions' => 0, 'clicks' => 0];
            $ctr = $st['impressions'] > 0 ? round(($st['clicks'] / $st['impressions']) * 100, 2) : 0.0;
            return array_merge($slot, [
                'impressions' => $st['impressions'],
                'clicks' => $st['clicks'],
                'ctr' => $ctr,
                'items' => $grouped[$slot['key']] ?? [],
            ]);
        }, \App\Support\BannerSlotRegistry::all());

        return response()->json([
            'days' => $days,
            'slots' => $slots,
        ]);
    }

    public function reorderPlacements(Request $request)
    {
        $validated = $request->validate([
            'slot_key' => ['required', 'string', 'in:' . implode(',', \App\Support\BannerSlotRegistry::keys())],
            'items' => 'required|array',
            'items.*.placement_id' => 'required|integer|exists:banner_placements,id',
            'items.*.sort_order' => 'required|integer|min:0',
            'items.*.columns' => 'nullable|integer|in:1,2,3',
        ]);

        \Illuminate\Support\Facades\DB::transaction(function () use ($validated) {
            foreach ($validated['items'] as $item) {
                $update = [
                    'slot_key' => $validated['slot_key'],
                    'sort_order' => (int) $item['sort_order'],
                ];
                if (isset($item['columns'])) {
                    $update['columns'] = (int) $item['columns'];
                }
                \App\Models\BannerPlacement::where('id', $item['placement_id'])->update($update);
            }
        });

        return $this->success('Banner yerleşim sırası güncellendi.');
    }
}
