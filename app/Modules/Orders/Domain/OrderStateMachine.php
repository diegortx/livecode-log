<?php

namespace App\Modules\Orders\Domain;

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\TransitionRejection;

/**
 * Regras de transição de status — função pura, sem banco nem framework.
 *
 * - de `none` vai para qualquer status (pedido pode nascer por um evento que não é `created`);
 * - só avança no ciclo, podendo pular etapas (ex.: ready_to_ship -> delivered);
 * - `cancelled` vale a partir de qualquer status não terminal;
 * - `delivered` e `cancelled` são terminais.
 */
final class OrderStateMachine
{
    public static function rejectionFor(OrderStatus $from, OrderStatus $to): ?TransitionRejection
    {
        if ($from->isTerminal()) {
            return TransitionRejection::TerminalState;
        }

        if ($to === OrderStatus::None) {
            return TransitionRejection::InvalidTransition;
        }

        if ($to === OrderStatus::Cancelled) {
            return null;
        }

        return $to->rank() > $from->rank() ? null : TransitionRejection::InvalidTransition;
    }

    public static function canTransition(OrderStatus $from, OrderStatus $to): bool
    {
        return self::rejectionFor($from, $to) === null;
    }
}
