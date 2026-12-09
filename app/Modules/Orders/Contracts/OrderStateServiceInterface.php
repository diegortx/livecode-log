<?php

namespace App\Modules\Orders\Contracts;

use App\Modules\Orders\Contracts\DTO\OrderSnapshot;
use App\Modules\Orders\Contracts\DTO\TimelineEvent;

/** Porta pública do módulo Orders, usada pelo orquestrador (Events). */
interface OrderStateServiceInterface
{
    /**
     * Calcula o estado do pedido a partir de TODOS os eventos conhecidos dele (sem persistir).
     *
     * @param  TimelineEvent[]  $events  eventos únicos do mesmo pedido, em qualquer ordem
     * @param  bool  $paymentLocked  true se o motorista já foi pago: delivered fica travado [A9]
     */
    public function replay(string $orderId, array $events, bool $paymentLocked = false): OrderSnapshot;

    /**
     * Faz o replay e grava o resultado no pedido.
     *
     * @param  TimelineEvent[]  $events
     */
    public function applyTimeline(string $orderId, array $events, bool $paymentLocked = false): OrderSnapshot;

    public function find(string $orderId): ?OrderSnapshot;
}
