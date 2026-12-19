<?php

namespace App\Models;

use App\Traits\DeleteTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    use DeleteTranslations;
    protected $fillable = [
        'theme_name',
        'user_id',
        'store_id',
        'title',
        'description',
        'background_image',
        'thumbnail_image',
        'mobile_image',
        'button_text',
        'button_color',
        'redirect_url',
        'location',
        'type',
        'display_order',
        'desktop_row',
        'desktop_columns',
        'starts_at',
        'ends_at',
        'target_audience',
        'device_visibility',
        'campaign_type',
        'campaign_id',
        'status',
        'title_color',
        'description_color',
        'background_color',
        'button_text_color',
        'button_hover_color',
    ];
    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'campaign_id' => 'integer',
    ];
    public $translationKeys = [
        'title',
        'description',
        'button_text'
    ];

    public function translations()
    {
        return $this->morphMany(Translation::class, 'translatable');
    }

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function related_translations()
    {
        return $this->hasMany(Translation::class, 'translatable_id')
            ->where('translatable_type', self::class);
    }

    public function placements()
    {
        return $this->hasMany(BannerPlacement::class, 'banner_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function scopeCurrentlyActive(Builder $query, ?\DateTimeInterface $now = null): Builder
    {
        $now ??= now();

        return $query
            ->where('status', 1)
            ->where(function (Builder $q) use ($now) {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
            })
            ->where(function (Builder $q) use ($now) {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
            });
    }
}
