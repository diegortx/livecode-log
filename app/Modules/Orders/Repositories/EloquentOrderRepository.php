<?php

namespace App\Modules\Orders\Repositories;

use App\Modules\Orders\Contracts\OrderRepositoryInterface;
use App\Modules\Orders\Models\Order;

class EloquentOrderRepository implements OrderRepositoryInterface
{
    public function findByOrderId(string $orderId): ?Order
    {
        return Order::where('order_id', $orderId)->first();
    }

    public function findOrCreate(string $orderId): Order
    {
        return Order::firstOrCreate(['order_id' => $orderId]);
    }

    public function save(Order $order): void
    {
        $order->save();
    }
}
