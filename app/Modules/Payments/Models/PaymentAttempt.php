<?php

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $driver_payment_id
 * @property int $attempt_number
 * @property int $amount_cents
 * @property \Illuminate\Support\Carbon $started_at
 * @property \Illuminate\Support\Carbon|null $finished_at
 * @property string|null $outcome
 * @property string|null $error
 */
class PaymentAttempt extends Model
{
    public const OUTCOME_PAID = 'paid';

    public const OUTCOME_FAILED = 'failed';

    public const OUTCOME_TIMEOUT = 'timeout';

    protected $table = 'payment_attempts';

    protected $fillable = [
        'driver_payment_id', 'attempt_number', 'amount_cents',
        'started_at', 'finished_at', 'outcome', 'error',
    ];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'attempt_number' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
