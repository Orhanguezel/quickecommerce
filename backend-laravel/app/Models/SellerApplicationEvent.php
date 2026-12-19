<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerApplicationEvent extends Model
{
    protected $table = 'seller_application_events';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'is_internal' => 'boolean',
        'meta_json' => 'array',
        'created_at' => 'datetime',
    ];

    public function application()
    {
        return $this->belongsTo(SellerApplication::class, 'seller_application_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
