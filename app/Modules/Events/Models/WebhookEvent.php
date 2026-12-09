<?php

namespace App\Modules\Events\Models;

use App\Modules\Events\Enums\EventOutcome;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $event_id
 * @property string $order_id
 * @property string $type
 * @property \Illuminate\Support\Carbon $occurred_at
 * @property array $payload
 * @property EventOutcome|null $outcome
 * @property string|null $reason
 * @property array|null $notes
 * @property \Illuminate\Support\Carbon|null $processed_at
 */
class WebhookEvent extends Model
{
    protected $table = 'webhook_events';

    protected $fillable = [
        'event_id', 'order_id', 'type', 'occurred_at', 'payload',
        'outcome', 'reason', 'notes', 'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
            'payload' => 'array',
            'outcome' => EventOutcome::class,
            'notes' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
