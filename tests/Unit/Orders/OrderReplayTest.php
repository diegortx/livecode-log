<?php

use App\Modules\Orders\Contracts\DTO\TimelineEvent;
use App\Modules\Orders\Contracts\OrderRepositoryInterface;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\TransitionRejection;
use App\Modules\Orders\Services\OrderStateService;

beforeEach(function () {
    // replay() é puro: o repositório não deve ser tocado.
    $this->service = new OrderStateService(Mockery::mock(OrderRepositoryInterface::class));
});

/** PED-100 na ordem de chegada do enunciado (duplicado já removido pelo módulo Events). */
function ped100(): array
{
    return [
        timelineEvent('evt-001', 'PED-100', 'created', '2026-11-26T09:00:00Z', 0, 'Loja A', 15000),
        timelineEvent('evt-002', 'PED-100', 'ready_to_ship', '2026-11-26T09:10:00Z', 1),
        timelineEvent('evt-004', 'PED-100', 'delivered', '2026-11-26T11:00:00Z', 2),
        timelineEvent('evt-003', 'PED-100', 'shipped', '2026-11-26T09:30:00Z', 3),
    ];
}

it('PED-100: termina delivered, todos aplicados e evt-003 marcado como fora de ordem', function () {
    $s = $this->service->replay('PED-100', ped100());

    expect($s->status)->toBe(OrderStatus::Delivered)
        ->and($s->store)->toBe('Loja A')
        ->and($s->valueCents)->toBe(15000)
        ->and($s->deliveredAt->format(DATE_ATOM))->toBe('2026-11-26T11:00:00+00:00');

    foreach (['evt-001', 'evt-002', 'evt-003', 'evt-004'] as $id) {
        expect($s->decisionFor($id)->applied)->toBeTrue("{$id} deveria ser aplicado");
    }

    expect($s->decisionFor('evt-003')->outOfOrder)->toBeTrue()
        ->and($s->decisionFor('evt-001')->outOfOrder)->toBeFalse()
        ->and($s->decisionFor('evt-002')->outOfOrder)->toBeFalse()
        ->and($s->decisionFor('evt-004')->outOfOrder)->toBeFalse();
});

it('PED-200: termina cancelled e o shipped após o cancelamento é ignorado (terminal_state)', function () {
    $s = $this->service->replay('PED-200', [
        timelineEvent('evt-010', 'PED-200', 'created', '2026-11-26T10:00:00Z', 0, 'Loja B', 8000),
        timelineEvent('evt-011', 'PED-200', 'cancelled', '2026-11-26T10:05:00Z', 1),
        timelineEvent('evt-012', 'PED-200', 'shipped', '2026-11-26T10:20:00Z', 2),
    ]);

    expect($s->status)->toBe(OrderStatus::Cancelled)
        ->and($s->deliveredAt)->toBeNull()
        ->and($s->decisionFor('evt-010')->applied)->toBeTrue()
        ->and($s->decisionFor('evt-011')->applied)->toBeTrue()
        ->and($s->decisionFor('evt-012')->applied)->toBeFalse()
        ->and($s->decisionFor('evt-012')->rejection)->toBe(TransitionRejection::TerminalState);
});

it('PED-300: delivered antes do created termina delivered com o valor do created', function () {
    // Só o delivered chegou: pedido delivered, mas sem valor ainda.
    $parcial = $this->service->replay('PED-300', [
        timelineEvent('evt-020', 'PED-300', 'delivered', '2026-11-26T12:00:00Z', 0),
    ]);

    expect($parcial->status)->toBe(OrderStatus::Delivered)
        ->and($parcial->hasKnownValue())->toBeFalse();

    // O created chega depois e preenche loja/valor.
    $s = $this->service->replay('PED-300', [
        timelineEvent('evt-020', 'PED-300', 'delivered', '2026-11-26T12:00:00Z', 0),
        timelineEvent('evt-021', 'PED-300', 'created', '2026-11-26T08:00:00Z', 1, 'Loja C', 20000),
    ]);

    expect($s->status)->toBe(OrderStatus::Delivered)
        ->and($s->store)->toBe('Loja C')
        ->and($s->valueCents)->toBe(20000)
        ->and($s->decisionFor('evt-020')->applied)->toBeTrue()
        ->and($s->decisionFor('evt-021')->applied)->toBeTrue()
        ->and($s->decisionFor('evt-021')->outOfOrder)->toBeTrue();
});

it('converge para o mesmo estado em qualquer ordem de chegada (24 permutações do PED-100)', function () {
    foreach (permutations(ped100()) as $perm) {
        $arrival = array_map(
            fn (TimelineEvent $e, int $i) => timelineEvent($e->eventId, $e->orderId, $e->status->value,
                $e->occurredAt->format(DATE_ATOM), $i, $e->store, $e->valueCents),
            $perm, array_keys($perm),
        );

        $s = $this->service->replay('PED-100', $arrival);

        expect($s->status)->toBe(OrderStatus::Delivered)
            ->and($s->valueCents)->toBe(15000)
            ->and(collect($s->decisions)->every(fn ($d) => $d->applied))->toBeTrue();
    }
});

it('pedido sem eventos fica none', function () {
    $s = $this->service->replay('PED-X', []);

    expect($s->status)->toBe(OrderStatus::None)->and($s->decisions)->toBe([]);
});

it('[A9] com pagamento feito, cancelamento atrasado é ignorado (already_paid) e delivered se mantém', function () {
    $events = [
        timelineEvent('e1', 'PED-9', 'created', '2026-11-26T09:00:00Z', 0, 'Loja', 1000),
        timelineEvent('e3', 'PED-9', 'delivered', '2026-11-26T11:00:00Z', 1),
        timelineEvent('e2', 'PED-9', 'cancelled', '2026-11-26T10:00:00Z', 2), // occurred antes, chegou depois
    ];

    $locked = $this->service->replay('PED-9', $events, paymentLocked: true);
    expect($locked->status)->toBe(OrderStatus::Delivered)
        ->and($locked->decisionFor('e2')->rejection)->toBe(TransitionRejection::AlreadyPaid)
        ->and($locked->decisionFor('e3')->applied)->toBeTrue();

    // Sem pagamento, a linha do tempo manda: cancelado antes da entrega.
    $unlocked = $this->service->replay('PED-9', $events);
    expect($unlocked->status)->toBe(OrderStatus::Cancelled)
        ->and($unlocked->decisionFor('e3')->rejection)->toBe(TransitionRejection::TerminalState);
});

it('no empate de occurred_at desempata pela posição no ciclo', function () {
    $s = $this->service->replay('PED-T', [
        timelineEvent('b', 'PED-T', 'shipped', '2026-11-26T10:00:00Z', 0),
        timelineEvent('a', 'PED-T', 'created', '2026-11-26T10:00:00Z', 1, 'Loja', 500),
    ]);

    expect($s->status)->toBe(OrderStatus::Shipped)
        ->and($s->decisionFor('a')->applied)->toBeTrue()
        ->and($s->decisionFor('b')->applied)->toBeTrue();
});

it('ordena corretamente datas com fusos diferentes', function () {
    $s = $this->service->replay('PED-TZ', [
        // 08:30 em -03:00 = 11:30Z, depois do shipped das 10:00Z
        timelineEvent('d', 'PED-TZ', 'delivered', '2026-11-26T08:30:00-03:00', 0),
        timelineEvent('s', 'PED-TZ', 'shipped', '2026-11-26T10:00:00Z', 1),
    ]);

    expect($s->status)->toBe(OrderStatus::Delivered)
        ->and($s->decisionFor('s')->applied)->toBeTrue()
        ->and($s->decisionFor('d')->applied)->toBeTrue();
});

it('evento repetindo o status atual é ignorado como invalid_transition', function () {
    $s = $this->service->replay('PED-R', [
        timelineEvent('x1', 'PED-R', 'shipped', '2026-11-26T10:00:00Z', 0),
        timelineEvent('x2', 'PED-R', 'shipped', '2026-11-26T10:05:00Z', 1),
    ]);

    expect($s->decisionFor('x2')->rejection)->toBe(TransitionRejection::InvalidTransition);
});
