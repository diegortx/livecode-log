<?php

namespace App\Modules\Orders\Contracts\DTO;

use App\Modules\Orders\Enums\OrderStatus;
use DateTimeImmutable;

/**
 * Estado do pedido após o replay + decisão por evento.
 * É o que sai do módulo Orders — nunca o model Eloquent.
 */
final readonly class OrderSnapshot
{
    /**
     * @param  array<string, EventDecision>  $decisions  indexado por event_id
     */
    public function __construct(
        public string $orderId,
        public OrderStatus $status,
        public ?string $store,
        public ?int $valueCents,
        public ?DateTimeImmutable $deliveredAt,
        public array $decisions = [],
    ) {}

    public function isDelivered(): bool
    {
        return $this->status === OrderStatus::Delivered;
    }

    public function hasKnownValue(): bool
    {
        return $this->valueCents !== null;
    }

    public function decisionFor(string $eventId): ?EventDecision
    {
        return $this->decisions[$eventId] ?? null;
    }
}
