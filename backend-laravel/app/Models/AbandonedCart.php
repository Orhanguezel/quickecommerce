<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbandonedCart extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'email',
        'session_id',
        'items_snapshot',
        'item_count',
        'cart_total',
        'currency_code',
        'recovery_variant',
        'recovered_order_master_id',
        'incentive_cost',
        'reminder_count_30d',
        'reminder_window_started_at',
        'last_reminded_at',
        'locale',
        'last_activity_at',
        'abandoned_at',
        'first_reminded_at',
        'second_reminded_at',
        'third_reminded_at',
        'recovered_at',
        'unsubscribed_at',
    ];

    protected $casts = [
        'items_snapshot'       => 'array',
        'cart_total'           => 'decimal:2',
        'incentive_cost'       => 'decimal:2',
        'item_count'           => 'integer',
        'reminder_count_30d'   => 'integer',
        'reminder_window_started_at' => 'datetime',
        'last_reminded_at'     => 'datetime',
        'last_activity_at'     => 'datetime',
        'abandoned_at'         => 'datetime',
        'first_reminded_at'    => 'datetime',
        'second_reminded_at'   => 'datetime',
        'third_reminded_at'    => 'datetime',
        'recovered_at'         => 'datetime',
        'unsubscribed_at'      => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function recoveredOrder(): BelongsTo
    {
        return $this->belongsTo(OrderMaster::class, 'recovered_order_master_id');
    }

    public function scopeVerifiedRecovery(Builder $query): Builder
    {
        return $query->whereNotNull('abandoned_carts.recovered_at')->whereHas('recoveredOrder', fn (Builder $order) => $order
            ->where('is_test', false)->where('payment_status', 'paid')
            ->whereColumn('order_masters.created_at', '>=', 'abandoned_carts.created_at')
            ->whereHas('orders', fn (Builder $details) => $details->where('status', '<>', 'cancelled')));
    }

    /** Order activity after the cart was last used. A customer match alone does not establish recovery. */
    public static function subsequentOrders(): Builder
    {
        return OrderMaster::query()->select('order_masters.id')->where('order_masters.is_test', false)
            ->whereRaw('order_masters.created_at >= COALESCE(abandoned_carts.last_activity_at, abandoned_carts.abandoned_at, abandoned_carts.created_at)')
            ->where(function (Builder $matches) {
                $matches->whereColumn('order_masters.customer_id', 'abandoned_carts.customer_id')
                    ->orWhere(function (Builder $session) {
                        $session->whereNotNull('abandoned_carts.session_id')->where('abandoned_carts.session_id', '<>', '')
                            ->whereColumn('order_masters.cart_session_id', 'abandoned_carts.session_id')
                            ->where(fn (Builder $owner) => $owner->whereNull('abandoned_carts.customer_id')
                                ->orWhereColumn('order_masters.customer_id', 'abandoned_carts.customer_id'));
                    });
            });
    }

    public function scopeWithoutSubsequentCheckout(Builder $query): Builder
    {
        return $query->whereNotExists(self::subsequentOrders()
            ->whereNotIn('order_masters.payment_status', ['failed', 'refunded'])
            ->whereHas('orders', fn (Builder $details) => $details->where('status', '<>', 'cancelled'))->toBase());
    }

    /** Human-readable stage for admin UI / logging. */
    public function stage(bool $verifiedRecovery = false): string
    {
        return match (true) {
            $verifiedRecovery                     => 'recovered',
            !is_null($this->recovered_at)         => 'recovery_unverified',
            !is_null($this->unsubscribed_at)      => 'unsubscribed',
            !is_null($this->third_reminded_at)    => 'reminded_3',
            !is_null($this->second_reminded_at)   => 'reminded_2',
            !is_null($this->first_reminded_at)    => 'reminded_1',
            !is_null($this->abandoned_at)         => 'abandoned',
            default                               => 'active',
        };
    }
}
