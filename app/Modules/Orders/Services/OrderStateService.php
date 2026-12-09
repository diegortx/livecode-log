<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\Contracts\DTO\EventDecision;
use App\Modules\Orders\Contracts\DTO\OrderSnapshot;
use App\Modules\Orders\Contracts\DTO\TimelineEvent;
use App\Modules\Orders\Contracts\OrderRepositoryInterface;
use App\Modules\Orders\Contracts\OrderStateServiceInterface;
use App\Modules\Orders\Domain\OrderStateMachine;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\TransitionRejection;
use DateTimeImmutable;

/**
 * Replay: o estado do pedido é sempre recalculado a partir de todos os eventos
 * conhecidos, ordenados pela linha do tempo. Assim a ordem de chegada não importa.
 */
class OrderStateService implements OrderStateServiceInterface
{
    public function __construct(private readonly OrderRepositoryInterface $orders) {}

    public function replay(string $orderId, array $events, bool $paymentLocked = false): OrderSnapshot
    {
        $timeline = $this->sortByTimeline($events);
        $outOfOrder = $this->detectOutOfOrder($timeline);

        $status = OrderStatus::None;
        $store = null;
        $valueCents = null;
        $deliveredAt = null;
        $decisions = [];

        foreach ($timeline as $event) {
            // Dados do pedido vêm do `created`, mesmo que ele chegue atrasado (PED-300).
            if ($event->status === OrderStatus::Created) {
                $store = $event->store ?? $store;
                $valueCents = $event->valueCents ?? $valueCents;
            }

            $rejection = $this->rejectionFor($status, $event->status, $paymentLocked);

            if ($rejection !== null) {
                $decisions[$event->eventId] = new EventDecision($event->eventId, false, $rejection);

                continue;
            }

            $status = $event->status;
            if ($status === OrderStatus::Delivered) {
                $deliveredAt = $event->occurredAt;
            }

            $decisions[$event->eventId] = new EventDecision(
                $event->eventId,
                true,
                outOfOrder: $outOfOrder[$event->eventId] ?? false,
            );
        }

        return new OrderSnapshot($orderId, $status, $store, $valueCents, $deliveredAt, $decisions);
    }

    public function applyTimeline(string $orderId, array $events, bool $paymentLocked = false): OrderSnapshot
    {
        $snapshot = $this->replay($orderId, $events, $paymentLocked);

        $order = $this->orders->findOrCreate($orderId);
        $order->status = $snapshot->status;
        $order->store = $snapshot->store;
        $order->value_cents = $snapshot->valueCents;
        $order->delivered_at = $snapshot->deliveredAt;
        $this->orders->save($order);

        return $snapshot;
    }

    public function find(string $orderId): ?OrderSnapshot
    {
        $order = $this->orders->findByOrderId($orderId);

        if ($order === null) {
            return null;
        }

        return new OrderSnapshot(
            $order->order_id,
            $order->status,
            $order->store,
            $order->value_cents,
            $order->delivered_at?->toDateTimeImmutable(),
        );
    }

    private function rejectionFor(OrderStatus $from, OrderStatus $to, bool $paymentLocked): ?TransitionRejection
    {
        // [A9] Motorista já pago: nenhum cancelamento (nem atrasado) desfaz o delivered.
        if ($paymentLocked && $to === OrderStatus::Cancelled) {
            return TransitionRejection::AlreadyPaid;
        }

        return OrderStateMachine::rejectionFor($from, $to);
    }

    /**
     * Ordena por occurred_at; empate desempata pela posição no ciclo e, por fim, pelo event_id
     * (determinístico).
     *
     * @param  TimelineEvent[]  $events
     * @return TimelineEvent[]
     */
    private function sortByTimeline(array $events): array
    {
        $sorted = array_values($events);

        usort($sorted, fn (TimelineEvent $a, TimelineEvent $b) => [$this->ts($a->occurredAt), $a->status->rank(), $a->eventId]
            <=> [$this->ts($b->occurredAt), $b->status->rank(), $b->eventId]);

        return $sorted;
    }

    /**
     * Um evento está "fora de ordem" se algum evento posterior na linha do tempo chegou antes dele.
     *
     * @param  TimelineEvent[]  $timeline  já ordenada
     * @return array<string, bool>
     */
    private function detectOutOfOrder(array $timeline): array
    {
        $result = [];
        $minArrivalAfter = PHP_INT_MAX;

        for ($i = count($timeline) - 1; $i >= 0; $i--) {
            $event = $timeline[$i];
            $result[$event->eventId] = $minArrivalAfter < $event->arrivalSequence;
            $minArrivalAfter = min($minArrivalAfter, $event->arrivalSequence);
        }

        return $result;
    }

    private function ts(DateTimeImmutable $date): string
    {
        // Normaliza para UTC com microssegundos: comparação textual segura.
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u');
    }
}
