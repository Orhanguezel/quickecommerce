<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class BannerPlacement extends Model
{
    protected $fillable = [
        'banner_id',
        'slot_key',
        'sort_order',
        'columns',
        'device_visibility',
        'target_audience',
        'status',
        'starts_at',
        'ends_at',
    ];

    protected $casts = [
        'banner_id' => 'integer',
        'sort_order' => 'integer',
        'columns' => 'integer',
        'status' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function banner()
    {
        return $this->belongsTo(Banner::class, 'banner_id');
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
