<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Enums\PaymentStatus;

/** Porta pública do módulo Payments, usada pelo orquestrador (Events). */
interface DriverPaymentServiceInterface
{
    /**
     * Garante que o motorista do pedido entregue seja pago — no máximo uma vez.
     * Idempotente: pode ser chamado quantas vezes for preciso.
     *
     * @param  int|null  $orderValueCents  valor do pedido; null se o `created` ainda não chegou
     */
    public function ensurePayment(string $orderId, ?int $orderValueCents): PaymentStatus;

    /**
     * Retenta os pagamentos `pending` (erro explícito do gateway) [A3].
     * Nunca toca em paid, processing, unknown, failed ou awaiting_value.
     *
     * @param  int  $minSecondsSinceLastAttempt  backoff: pula quem tentou há menos que isso
     * @return array<string, PaymentStatus> status final por order_id retentado
     */
    public function retryPending(int $minSecondsSinceLastAttempt = 0): array;

    public function statusFor(string $orderId): ?PaymentStatus;

    public function isPaid(string $orderId): bool;
}
