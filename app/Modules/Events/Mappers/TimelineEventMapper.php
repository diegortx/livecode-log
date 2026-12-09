<?php

namespace App\Modules\Events\Mappers;

use App\Modules\Events\Models\WebhookEvent;
use App\Modules\Events\Validation\EventValidator;
use App\Modules\Orders\Contracts\DTO\TimelineEvent;
use App\Modules\Orders\Enums\OrderStatus;

/** Traduz o model do módulo Events para o DTO do módulo Orders [A8]. */
final class TimelineEventMapper
{
    public function toTimeline(WebhookEvent $event): TimelineEvent
    {
        $isCreated = $event->type === OrderStatus::Created->value;
        $value = $event->payload['value'] ?? null;

        return new TimelineEvent(
            eventId: $event->event_id,
            orderId: $event->order_id,
            status: OrderStatus::fromEventType($event->type),
            occurredAt: $event->occurred_at,
            arrivalSequence: $event->id,
            store: $isCreated ? ($event->payload['store'] ?? null) : null,
            valueCents: $isCreated && is_numeric($value) ? EventValidator::toCents($value) : null,
        );
    }
}
