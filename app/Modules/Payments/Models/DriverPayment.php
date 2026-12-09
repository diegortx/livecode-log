<?php

namespace App\Modules\Payments\Models;

use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $order_id
 * @property int|null $amount_cents
 * @property PaymentStatus $status
 * @property int $attempts
 * @property string|null $last_error
 * @property \Illuminate\Support\Carbon|null $paid_at
 */
class DriverPayment extends Model
{
    protected $table = 'driver_payments';

    protected $fillable = ['order_id', 'amount_cents', 'status', 'attempts', 'last_error', 'paid_at'];

    protected $attributes = [
        'status' => 'awaiting_value',
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount_cents' => 'integer',
            'attempts' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function attemptsLog(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class)->orderBy('attempt_number');
    }
}
