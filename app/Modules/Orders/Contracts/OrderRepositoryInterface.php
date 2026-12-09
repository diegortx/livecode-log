<?php

namespace App\Modules\Orders\Contracts;

use App\Modules\Orders\Models\Order;

/** Acesso a dados de pedidos. Uso interno do módulo Orders. */
interface OrderRepositoryInterface
{
    public function findByOrderId(string $orderId): ?Order;

    /** Busca o pedido; se não existir, cria com status `none`. */
    public function findOrCreate(string $orderId): Order;

    public function save(Order $order): void;
}
