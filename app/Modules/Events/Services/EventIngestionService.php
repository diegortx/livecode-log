<?php

namespace App\Modules\Events\Services;

use App\Modules\Events\Contracts\EventRepositoryInterface;
use App\Modules\Events\DTO\EventResult;
use App\Modules\Events\Models\WebhookEvent;
use App\Modules\Events\Validation\EventValidator;

/**
 * Porta de entrada de UM evento: valida -> deduplica -> grava.
 * Devolve o model gravado (evento novo, segue para o replay) ou um EventResult final
 * (erro de validação ou duplicado).
 */
class EventIngestionService
{
    public function __construct(
        private readonly EventValidator $validator,
        private readonly EventRepositoryInterface $events,
    ) {}

    public function ingest(mixed $raw): WebhookEvent|EventResult
    {
        $incoming = $this->validator->validate($raw);

        if ($incoming instanceof EventResult) {
            return $incoming;
        }

        $stored = $this->events->storeIfNew($incoming);

        if ($stored !== null) {
            return $stored;
        }

        // Duplicado. Se o conteúdo diverge do original, sinaliza (sem reprocessar).
        $original = $this->events->findByEventId($incoming->eventId);
        $notes = $original !== null && $this->differs($original, $incoming->orderId, $incoming->type, $incoming->occurredAt, $incoming->payload)
            ? ['payload_mismatch']
            : [];

        return EventResult::duplicate($incoming->eventId, $incoming->orderId, $notes);
    }

    private function differs(WebhookEvent $original, string $orderId, string $type, \DateTimeImmutable $occurredAt, array $payload): bool
    {
        return $original->order_id !== $orderId
            || $original->type !== $type
            || $original->occurred_at->getTimestamp() !== $occurredAt->getTimestamp()
            || $original->payload != $payload;
    }
}
