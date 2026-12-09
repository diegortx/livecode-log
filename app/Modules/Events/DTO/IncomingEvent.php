<?php

namespace App\Modules\Events\DTO;

use DateTimeImmutable;

/** Evento que passou na validação, já normalizado (data parseada, valor em centavos). */
final readonly class IncomingEvent
{
    public function __construct(
        public string $eventId,
        public string $orderId,
        public string $type,
        public DateTimeImmutable $occurredAt,
        public array $payload,
        public ?string $store = null,
        public ?int $valueCents = null,
    ) {}
}
