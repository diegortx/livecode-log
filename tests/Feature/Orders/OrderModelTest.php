<?php

use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use Illuminate\Database\UniqueConstraintViolationException;

it('cria pedido com status none e sem valor por padrão', function () {
    $order = Order::create(['order_id' => 'PED-300']);

    $fresh = $order->fresh();
    expect($fresh->status)->toBe(OrderStatus::None)
        ->and($fresh->value_cents)->toBeNull()
        ->and($fresh->hasKnownValue())->toBeFalse();
});

it('persiste status como enum e valor em centavos', function () {
    Order::create([
        'order_id' => 'PED-100',
        'status' => OrderStatus::Delivered,
        'store' => 'Loja A',
        'value_cents' => 15000,
        'delivered_at' => '2026-11-26T11:00:00Z',
    ]);

    $order = Order::where('order_id', 'PED-100')->sole();
    expect($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->value_cents)->toBe(15000)
        ->and($order->hasKnownValue())->toBeTrue()
        ->and($order->delivered_at->toIso8601ZuluString())->toBe('2026-11-26T11:00:00Z');
});

it('garante um único registro por order_id no banco', function () {
    Order::create(['order_id' => 'PED-100']);

    Order::create(['order_id' => 'PED-100']);
})->throws(UniqueConstraintViolationException::class);
