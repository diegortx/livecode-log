<?php

use App\Modules\Orders\Enums\OrderStatus;

it('ordena os status pelo ciclo de vida', function () {
    expect(OrderStatus::None->rank())->toBeLessThan(OrderStatus::Created->rank())
        ->and(OrderStatus::Created->rank())->toBeLessThan(OrderStatus::ReadyToShip->rank())
        ->and(OrderStatus::ReadyToShip->rank())->toBeLessThan(OrderStatus::Shipped->rank())
        ->and(OrderStatus::Shipped->rank())->toBeLessThan(OrderStatus::Delivered->rank());
});

it('marca apenas delivered e cancelled como terminais', function (OrderStatus $status, bool $terminal) {
    expect($status->isTerminal())->toBe($terminal);
})->with([
    [OrderStatus::None, false],
    [OrderStatus::Created, false],
    [OrderStatus::ReadyToShip, false],
    [OrderStatus::Shipped, false],
    [OrderStatus::Delivered, true],
    [OrderStatus::Cancelled, true],
]);

it('converte os tipos de evento do enunciado', function (string $type, OrderStatus $expected) {
    expect(OrderStatus::fromEventType($type))->toBe($expected);
})->with([
    ['created', OrderStatus::Created],
    ['ready_to_ship', OrderStatus::ReadyToShip],
    ['shipped', OrderStatus::Shipped],
    ['delivered', OrderStatus::Delivered],
    ['cancelled', OrderStatus::Cancelled],
]);

it('rejeita tipos de evento desconhecidos e o status interno none', function (string $type) {
    expect(OrderStatus::fromEventType($type))->toBeNull();
})->with(['none', 'refunded', '', 'DELIVERED']);
