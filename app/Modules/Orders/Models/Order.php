<?php

namespace App\Modules\Orders\Models;

use App\Modules\Orders\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $order_id
 * @property OrderStatus $status
 * @property string|null $store
 * @property int|null $value_cents
 * @property \Illuminate\Support\Carbon|null $delivered_at
 */
class Order extends Model
{
    protected $table = 'orders';

    protected $fillable = ['order_id', 'status', 'store', 'value_cents', 'delivered_at'];

    protected $attributes = [
        'status' => 'none',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'value_cents' => 'integer',
            'delivered_at' => 'datetime',
        ];
    }

    public function hasKnownValue(): bool
    {
        return $this->value_cents !== null;
    }
}
