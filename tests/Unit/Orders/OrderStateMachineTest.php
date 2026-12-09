<?php

use App\Modules\Orders\Domain\OrderStateMachine;
use App\Modules\Orders\Enums\OrderStatus as S;
use App\Modules\Orders\Enums\TransitionRejection as R;

it('aceita transições válidas', function (S $from, S $to) {
    expect(OrderStateMachine::rejectionFor($from, $to))->toBeNull()
        ->and(OrderStateMachine::canTransition($from, $to))->toBeTrue();
})->with([
    'fluxo natural: none -> created' => [S::None, S::Created],
    'fluxo natural: created -> ready_to_ship' => [S::Created, S::ReadyToShip],
    'fluxo natural: ready_to_ship -> shipped' => [S::ReadyToShip, S::Shipped],
    'fluxo natural: shipped -> delivered' => [S::Shipped, S::Delivered],
    'pula etapa: created -> shipped' => [S::Created, S::Shipped],
    'pula etapa: ready_to_ship -> delivered (PED-100 fora de ordem)' => [S::ReadyToShip, S::Delivered],
    'nasce sem created: none -> delivered (PED-300)' => [S::None, S::Delivered],
    'nasce sem created: none -> shipped' => [S::None, S::Shipped],
    'cancela: none -> cancelled' => [S::None, S::Cancelled],
    'cancela: created -> cancelled' => [S::Created, S::Cancelled],
    'cancela: ready_to_ship -> cancelled' => [S::ReadyToShip, S::Cancelled],
    'cancela: shipped -> cancelled' => [S::Shipped, S::Cancelled],
]);

it('recusa a partir de estado terminal', function (S $from, S $to) {
    expect(OrderStateMachine::rejectionFor($from, $to))->toBe(R::TerminalState);
})->with([
    'cancelled -> shipped (PED-200)' => [S::Cancelled, S::Shipped],
    'cancelled -> delivered' => [S::Cancelled, S::Delivered],
    'cancelled -> cancelled' => [S::Cancelled, S::Cancelled],
    'delivered -> cancelled' => [S::Delivered, S::Cancelled],
    'delivered -> delivered' => [S::Delivered, S::Delivered],
    'delivered -> created' => [S::Delivered, S::Created],
]);

it('recusa voltar ou repetir status', function (S $from, S $to) {
    expect(OrderStateMachine::rejectionFor($from, $to))->toBe(R::InvalidTransition);
})->with([
    'shipped -> ready_to_ship' => [S::Shipped, S::ReadyToShip],
    'shipped -> created' => [S::Shipped, S::Created],
    'ready_to_ship -> ready_to_ship' => [S::ReadyToShip, S::ReadyToShip],
    'created -> created' => [S::Created, S::Created],
    'qualquer -> none' => [S::Created, S::None],
]);
