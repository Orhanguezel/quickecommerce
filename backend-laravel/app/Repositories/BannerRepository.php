<?php

namespace App\Repositories;

use App\Interfaces\BannerInterface;
use App\Models\Banner;
use App\Models\Translation;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class BannerRepository implements BannerInterface
{
    public function __construct(protected Banner $banner, protected Translation $translation)
    {

    }

    public function translationKeys(): mixed
    {
        return $this->banner->translationKeys;
    }

    public function getPaginatedBanner(
        int|string $per_page,
        int        $page,
        string     $language,
        string     $search,
        string     $sortField,
        string     $sort,
        array      $filters
    )
    {
        $query = Banner::query();

        // Apply search filter if search parameter exists
        if (!empty($search)) {
            $query->where(function ($q) use ($search, $language) {
                $q->whereHas('related_translations', function ($subQuery) use ($search, $language) {
                    $subQuery->where('language', $language)
                        ->where('value', 'like', "%{$search}%");
                })
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // Apply sorting
        if (!empty($sortField) && !empty($sort)) {
            if ($sortField === 'order') {
                $sortField = 'display_order';
            }
            $query->orderBy($sortField, $sort);
        }

        // Paginate the results
        return $query->with(['related_translations', 'placements'])->paginate($per_page ?? 10);
    }


    public function store(array $data)
    {
        try {
            $placements = is_array($data['placements'] ?? null) ? $data['placements'] : null;
            $data = Arr::except($data, ['translations', 'placements']);
            $banner = Banner::create([
                'theme_name' => $data['theme_name'],
                'user_id' => auth('api')->id(),
                'store_id' => $data['store_id'] ?? null,
                'title' => $data['title'],
                'title_color' => $data['title_color'] ?? null,
                'description' => $data['description'] ?? null,
                'description_color' => $data['description_color'] ?? null,
                'background_image' => $data['background_image'] ?? null,
                'background_color' => $data['background_color'] ?? null,
                'thumbnail_image' => $data['thumbnail_image'] ?? null,
                'mobile_image' => $data['mobile_image'] ?? null,
                'button_text' => $data['button_text'] ?? null,
                'button_text_color' => $data['button_text_color'] ?? null,
                'button_hover_color' => $data['button_hover_color'] ?? null,
                'button_color' => $data['button_color'] ?? null,
                'redirect_url' => $data['redirect_url'] ?? null,
                'location' => 'home_page',
                'type' => $data['type'] ?? null,
                'display_order' => (int)($data['order'] ?? 0),
                'desktop_row' => (int)($data['desktop_row'] ?? 1),
                'desktop_columns' => (int)($data['desktop_columns'] ?? 3),
                'starts_at' => $data['starts_at'] ?? null,
                'ends_at' => $data['ends_at'] ?? null,
                'target_audience' => $data['target_audience'] ?? 'all',
                'device_visibility' => $data['device_visibility'] ?? 'all',
                'campaign_type' => $data['campaign_type'] ?? null,
                'campaign_id' => !empty($data['campaign_id']) ? (int) $data['campaign_id'] : null,
                'status' => 1,
            ]);
            $this->syncPlacements($banner, $placements);
            return $banner->id;
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function getBannerById(int|string $id)
    {
        try {
            $banner = Banner::with('related_translations', 'creator', 'store', 'placements')->findorfail($id);
            if ($banner) {
                return $banner;
            } else {
                return false;
            }
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function update(array $data)
    {
        try {
            $banner = Banner::findOrFail($data['id']);
            $hasPlacementsKey = array_key_exists('placements', $data);
            $placements = is_array($data['placements'] ?? null) ? $data['placements'] : null;
            $data = Arr::except($data, ['translations', 'placements']);
            $banner->update([
                'theme_name' => $data['theme_name'],
                'user_id' => auth('api')->id(),
                'store_id' => $data['store_id'] ?? null,
                'title' => $data['title'],
                'title_color' => $data['title_color'] ?? null,
                'description' => $data['description'] ?? null,
                'description_color' => $data['description_color'] ?? null,
                'background_image' => $data['background_image'] ?? null,
                'background_color' => $data['background_color'] ?? null,
                'thumbnail_image' => $data['thumbnail_image'] ?? null,
                'mobile_image' => array_key_exists('mobile_image', $data) ? $data['mobile_image'] : $banner->mobile_image,
                'button_text' => $data['button_text'] ?? null,
                'button_text_color' => $data['button_text_color'] ?? null,
                'button_hover_color' => $data['button_hover_color'] ?? null,
                'button_color' => $data['button_color'] ?? null,
                'redirect_url' => $data['redirect_url'] ?? null,
                'location' => 'home_page',
                'type' => $data['type'] ?? null,
                'display_order' => (int)($data['order'] ?? 0),
                'desktop_row' => (int)($data['desktop_row'] ?? 1),
                'desktop_columns' => (int)($data['desktop_columns'] ?? 3),
                'starts_at' => array_key_exists('starts_at', $data) ? $data['starts_at'] : $banner->starts_at,
                'ends_at' => array_key_exists('ends_at', $data) ? $data['ends_at'] : $banner->ends_at,
                'target_audience' => $data['target_audience'] ?? $banner->target_audience ?? 'all',
                'device_visibility' => $data['device_visibility'] ?? $banner->device_visibility ?? 'all',
                'campaign_type' => array_key_exists('campaign_type', $data) ? $data['campaign_type'] : $banner->campaign_type,
                'campaign_id' => array_key_exists('campaign_id', $data) ? (!empty($data['campaign_id']) ? (int) $data['campaign_id'] : null) : $banner->campaign_id,
            ]);

            if ($hasPlacementsKey) {
                $this->syncPlacements($banner, $placements);
            }

            return $banner->id;
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    protected function syncPlacements(Banner $banner, ?array $placements): void
    {
        if ($placements === null) {
            return;
        }

        $banner->placements()->delete();

        foreach ($placements as $index => $placement) {
            $slotKey = $placement['slot_key'] ?? null;
            if (!\App\Support\BannerSlotRegistry::isValid($slotKey)) {
                continue;
            }
            $banner->placements()->create([
                'slot_key' => $slotKey,
                'sort_order' => (int) ($placement['sort_order'] ?? $index),
                'columns' => max(1, min(3, (int) ($placement['columns'] ?? $banner->desktop_columns ?? 1))),
                'device_visibility' => $placement['device_visibility'] ?? $banner->device_visibility ?? 'all',
                'target_audience' => $placement['target_audience'] ?? $banner->target_audience ?? 'all',
                'status' => isset($placement['status']) ? (int) $placement['status'] : 1,
                'starts_at' => $placement['starts_at'] ?? null,
                'ends_at' => $placement['ends_at'] ?? null,
            ]);
        }
    }

    public function changeStatus(int $id)
    {
        $banner = Banner::find($id);

        if ($banner) {
            $banner->update(['status' => !$banner->status]);
            return true;
        }

        return false;
    }

    public function delete(int|string $id)
    {
        try {
            $banner = Banner::findOrFail($id);
            $this->deleteTranslation($banner->id, Banner::class);
            $banner->delete();
            return true;
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    private function deleteTranslation(int|string $id, string $translatable_type)
    {
        try {
            $translation = Translation::where('translatable_id', $id)
                ->where('translatable_type', $translatable_type)
                ->delete();
            return true;
        } catch (\Throwable $th) {
            throw $th;
        }
    }

    public function storeTranslation(Request $request, int|string $refid, string $refPath, array $colNames): bool
    {
        $translations = [];
        if ($request['translations']) {
            foreach ($request['translations'] as $translation) {
                foreach ($colNames as $key) {

                    // Fallback value if translation key does not exist
                    $translatedValue = $translation[$key] ?? null;

                    // Skip translation if the value is NULL
                    if ($translatedValue === null) {
                        continue; // Skip this field if it's NULL
                    }
                    // Collect translation data
                    $translations[] = [
                        'translatable_type' => $refPath,
                        'translatable_id' => $refid,
                        'language' => $translation['language_code'],
                        'key' => $key,
                        'value' => $translatedValue,
                    ];
                }
            }
        }
        if (count($translations)) {
            $this->translation->insert($translations);
        }
        return true;
    }

    public function updateTranslation(Request $request, int|string $refid, string $refPath, array $colNames): bool
    {
        $translations = [];
        if ($request['translations']) {
            foreach ($request['translations'] as $translation) {
                foreach ($colNames as $key) {

                    // Fallback value if translation key does not exist
                    $translatedValue = $translation[$key] ?? null;

                    // Skip translation if the value is NULL
                    if ($translatedValue === null) {
                        continue; // Skip this field if it's NULL
                    }

                    $trans = $this->translation->where('translatable_type', $refPath)->where('translatable_id', $refid)
                        ->where('language', $translation['language_code'])->where('key', $key)->first();
                    if ($trans != null) {
                        $trans->value = $translatedValue;
                        $trans->save();
                    } else {
                        $translations[] = [
                            'translatable_type' => $refPath,
                            'translatable_id' => $refid,
                            'language' => $translation['language_code'],
                            'key' => $key,
                            'value' => $translatedValue,
                        ];
                    }
                }
            }
        }
        if (count($translations)) {
            $this->translation->insert($translations);
        }
        return true;
    }
}

