<?php

namespace App\Modules\Orders\Contracts\DTO;

use App\Modules\Orders\Enums\OrderStatus;
use DateTimeImmutable;

/**
 * Evento já validado, na linguagem do módulo Orders [A8].
 * Quem chama (módulo Events) converte o seu model para este DTO,
 * assim Orders não depende de Events.
 */
final readonly class TimelineEvent
{
    public function __construct(
        public string $eventId,
        public string $orderId,
        public OrderStatus $status,
        public DateTimeImmutable $occurredAt,
        /** Ordem de chegada (menor = chegou antes). Usada para detectar `out_of_order`. */
        public int $arrivalSequence,
        public ?string $store = null,
        public ?int $valueCents = null,
    ) {}
}
