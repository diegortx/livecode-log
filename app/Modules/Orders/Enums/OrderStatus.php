<?php

namespace App\Modules\Orders\Enums;

/**
 * Status do pedido. Os valores (exceto `none`) coincidem com o `type` dos eventos.
 * `none` = pedido conhecido só por eventos que não são `created` (ex.: PED-300).
 */
enum OrderStatus: string
{
    case None = 'none';
    case Created = 'created';
    case ReadyToShip = 'ready_to_ship';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    /** Posição no ciclo de vida; usada para "só avança" e desempate na ordenação. */
    public function rank(): int
    {
        return match ($this) {
            self::None => 0,
            self::Created => 1,
            self::ReadyToShip => 2,
            self::Shipped => 3,
            self::Delivered => 4,
            self::Cancelled => 5,
        };
    }

    public function isTerminal(): bool
    {
        return $this === self::Delivered || $this === self::Cancelled;
    }

    /** Converte o `type` de um evento; `none` não é um tipo de evento válido. */
    public static function fromEventType(string $type): ?self
    {
        $status = self::tryFrom($type);

        return $status === self::None ? null : $status;
    }
}
