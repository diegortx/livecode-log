<?php

use App\Modules\Orders\Contracts\OrderRepositoryInterface;
use App\Modules\Orders\Contracts\OrderStateServiceInterface;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Repositories\EloquentOrderRepository;
use App\Modules\Orders\Services\OrderStateService;

it('resolve os contratos do módulo Orders pelo container', function () {
    expect(app(OrderRepositoryInterface::class))->toBeInstanceOf(EloquentOrderRepository::class)
        ->and(app(OrderStateServiceInterface::class))->toBeInstanceOf(OrderStateService::class);
});

it('applyTimeline grava o resultado do replay no pedido', function () {
    $service = app(OrderStateServiceInterface::class);

    $service->applyTimeline('PED-300', [
        timelineEvent('evt-020', 'PED-300', 'delivered', '2026-11-26T12:00:00Z', 0),
        timelineEvent('evt-021', 'PED-300', 'created', '2026-11-26T08:00:00Z', 1, 'Loja C', 20000),
    ]);

    $order = Order::where('order_id', 'PED-300')->sole();
    expect($order->status)->toBe(OrderStatus::Delivered)
        ->and($order->store)->toBe('Loja C')
        ->and($order->value_cents)->toBe(20000)
        ->and($order->delivered_at->toIso8601ZuluString())->toBe('2026-11-26T12:00:00Z');
});

it('reaplicar a timeline atualiza o mesmo pedido (sem duplicar linha)', function () {
    $service = app(OrderStateServiceInterface::class);

    $delivered = timelineEvent('evt-020', 'PED-300', 'delivered', '2026-11-26T12:00:00Z', 0);
    $created = timelineEvent('evt-021', 'PED-300', 'created', '2026-11-26T08:00:00Z', 1, 'Loja C', 20000);

    $service->applyTimeline('PED-300', [$delivered]);
    expect(Order::where('order_id', 'PED-300')->sole()->value_cents)->toBeNull();

    $service->applyTimeline('PED-300', [$delivered, $created]);
    $service->applyTimeline('PED-300', [$delivered, $created]);

    expect(Order::where('order_id', 'PED-300')->count())->toBe(1)
        ->and(Order::where('order_id', 'PED-300')->sole()->value_cents)->toBe(20000);
});

it('find devolve um snapshot (DTO), não o model', function () {
    $service = app(OrderStateServiceInterface::class);
    expect($service->find('PED-404'))->toBeNull();

    $service->applyTimeline('PED-200', [
        timelineEvent('evt-010', 'PED-200', 'created', '2026-11-26T10:00:00Z', 0, 'Loja B', 8000),
        timelineEvent('evt-011', 'PED-200', 'cancelled', '2026-11-26T10:05:00Z', 1),
    ]);

    $snapshot = $service->find('PED-200');
    expect($snapshot->status)->toBe(OrderStatus::Cancelled)
        ->and($snapshot->valueCents)->toBe(8000)
        ->and($snapshot->isDelivered())->toBeFalse();
});
