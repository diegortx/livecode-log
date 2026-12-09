<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Models\DriverPayment;
use App\Modules\Payments\Models\PaymentAttempt;

/** Acesso a dados de pagamentos. Uso interno do módulo Payments. */
interface DriverPaymentRepositoryInterface
{
    public function findByOrderId(string $orderId): ?DriverPayment;

    /** Busca com lock de linha (SELECT ... FOR UPDATE); cria se não existir. Chamar dentro de transação. */
    public function lockOrCreate(string $orderId): DriverPayment;

    public function save(DriverPayment $payment): void;

    /**
     * Pagamentos `pending` cuja última atualização tem pelo menos $minSeconds (backoff).
     *
     * @return iterable<DriverPayment>
     */
    public function pendingForRetry(int $minSeconds = 0): iterable;

    public function startAttempt(DriverPayment $payment): PaymentAttempt;

    public function finishAttempt(PaymentAttempt $attempt, string $outcome, ?string $error = null): void;

    /** Executa o callback numa transação de banco. */
    public function transaction(callable $callback): mixed;
}
