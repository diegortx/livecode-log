<?php

namespace App\Modules\Events\Validation;

use App\Modules\Events\DTO\EventResult;
use App\Modules\Events\DTO\IncomingEvent;
use App\Modules\Orders\Enums\OrderStatus;
use DateTimeImmutable;
use Exception;

/**
 * Valida UM evento cru [A6]/[A7]. Nunca lança exceção: devolve o evento normalizado
 * ou um EventResult de erro — um evento ruim não derruba o lote.
 */
final class EventValidator
{
    public const REASON = 'invalid_event';

    public function validate(mixed $raw): IncomingEvent|EventResult
    {
        if (! is_array($raw)) {
            return EventResult::error(null, null, self::REASON, 'event must be an object');
        }

        $eventId = $this->nonEmptyString($raw['event_id'] ?? null);
        $orderId = $this->nonEmptyString($raw['order_id'] ?? null);

        $fail = fn (string $detail) => EventResult::error($eventId, $orderId, self::REASON, $detail);

        if ($eventId === null) {
            return $fail('event_id is required');
        }
        if ($orderId === null) {
            return $fail('order_id is required');
        }

        $type = $raw['type'] ?? null;
        if (! is_string($type) || OrderStatus::fromEventType($type) === null) {
            return $fail('unknown type: '.(is_scalar($type) ? (string) $type : gettype($type)));
        }

        $occurredAt = $this->parseDate($raw['occurred_at'] ?? null);
        if ($occurredAt === null) {
            return $fail('occurred_at must be an ISO-8601 date');
        }

        $payload = $raw['payload'] ?? [];
        if (! is_array($payload)) {
            return $fail('payload must be an object');
        }

        $store = null;
        $valueCents = null;

        if ($type === OrderStatus::Created->value) {
            $value = $payload['value'] ?? null;
            if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
                return $fail('created requires numeric payload.value');
            }
            if ((float) $value < 0) {
                return $fail('payload.value must be >= 0');
            }
            $valueCents = self::toCents($value);
            $store = isset($payload['store']) && is_string($payload['store']) ? $payload['store'] : null;
        }

        return new IncomingEvent($eventId, $orderId, $type, $occurredAt, $payload, $store, $valueCents);
    }

    private function nonEmptyString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            return null;
        }
    }

    /** Dinheiro em centavos inteiros: evita erro de ponto flutuante. */
    public static function toCents(int|float|string $value): int
    {
        return (int) round(((float) $value) * 100);
    }
}
