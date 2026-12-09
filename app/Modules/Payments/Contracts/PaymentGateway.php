<?php

namespace App\Modules\Payments\Contracts;

use App\Modules\Payments\Exceptions\PaymentFailedException;
use App\Modules\Payments\Exceptions\PaymentTimeoutException;

/**
 * Serviço externo de pagamento ao motorista (assinatura do enunciado).
 *
 * Contrato de erro que esperamos da implementação real:
 * - PaymentFailedException: o gateway respondeu "não paguei" → seguro tentar de novo;
 * - PaymentTimeoutException: sem resposta → NÃO sabemos se pagou → não retentar sozinho.
 */
interface PaymentGateway
{
    /**
     * @throws PaymentFailedException
     * @throws PaymentTimeoutException
     */
    public function pay(string $orderId, float $amount): void;
}
