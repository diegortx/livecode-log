<?php

namespace App\Modules\Events\Repositories;

use App\Modules\Events\Contracts\EventRepositoryInterface;
use App\Modules\Events\DTO\EventResult;
use App\Modules\Events\DTO\IncomingEvent;
use App\Modules\Events\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

class EloquentEventRepository implements EventRepositoryInterface
{
    public function findByEventId(string $eventId): ?WebhookEvent
    {
        return WebhookEvent::where('event_id', $eventId)->first();
    }

    public function storeIfNew(IncomingEvent $event): ?WebhookEvent
    {
        try {
            return WebhookEvent::create([
                'event_id' => $event->eventId,
                'order_id' => $event->orderId,
                'type' => $event->type,
                'occurred_at' => $event->occurredAt,
                'payload' => $event->payload,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function forOrder(string $orderId): Collection
    {
        return WebhookEvent::where('order_id', $orderId)->orderBy('id')->get();
    }

    public function saveResult(string $eventId, EventResult $result): void
    {
        WebhookEvent::where('event_id', $eventId)->update([
            'outcome' => $result->outcome->value,
            'reason' => $result->reason,
            'notes' => json_encode($result->notes),
            'processed_at' => now(),
        ]);
    }
}
