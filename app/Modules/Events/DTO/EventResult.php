<?php

namespace App\Modules\Events\DTO;

use App\Modules\Events\Enums\EventOutcome;

/** Resultado de um evento, como é devolvido ao chamador (CLI/API/testes). */
final readonly class EventResult
{
    /**
     * @param  string[]  $notes  observações (ex.: out_of_order, payload_mismatch)
     * @param  string|null  $payment  status do pagamento, quando o evento é do pedido entregue [A6]
     */
    public function __construct(
        public ?string $eventId,
        public ?string $orderId,
        public EventOutcome $outcome,
        public ?string $reason = null,
        public array $notes = [],
        public ?string $payment = null,
    ) {}

    public static function error(?string $eventId, ?string $orderId, string $reason, string $detail): self
    {
        return new self($eventId, $orderId, EventOutcome::Error, $reason, [$detail]);
    }

    public static function duplicate(string $eventId, string $orderId, array $notes = []): self
    {
        return new self($eventId, $orderId, EventOutcome::Ignored, 'duplicate', $notes);
    }

    public function withPayment(?string $payment): self
    {
        return new self($this->eventId, $this->orderId, $this->outcome, $this->reason, $this->notes, $payment);
    }

    public function toArray(): array
    {
        return [
            'event_id' => $this->eventId,
            'order_id' => $this->orderId,
            'outcome' => $this->outcome->value,
            'reason' => $this->reason,
            'notes' => $this->notes,
            'payment' => $this->payment,
        ];
    }
}
