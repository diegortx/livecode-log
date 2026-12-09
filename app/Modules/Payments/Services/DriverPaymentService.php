<?php

namespace App\Modules\Payments\Services;

use App\Modules\Payments\Contracts\DriverPaymentRepositoryInterface;
use App\Modules\Payments\Contracts\DriverPaymentServiceInterface;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Exceptions\PaymentFailedException;
use App\Modules\Payments\Models\DriverPayment;
use App\Modules\Payments\Models\PaymentAttempt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pagamento do motorista em 3 passos [A1]:
 *
 * 1. Transação curta com lock: decide se pode pagar e RESERVA (status = processing)
 *    + grava a tentativa. Depois do commit, nenhum outro processo chama o gateway.
 * 2. Chama o gateway FORA da transação (não segura lock durante I/O externo lento).
 * 3. Registra o desfecho: paid | pending (erro explícito, retentável) | unknown (ambíguo).
 */
class DriverPaymentService implements DriverPaymentServiceInterface
{
    public const DRIVER_SHARE_PERCENT = 10;

    public function __construct(
        private readonly DriverPaymentRepositoryInterface $payments,
        private readonly PaymentGateway $gateway,
        private readonly int $maxAttempts = 5,
    ) {}

    public function ensurePayment(string $orderId, ?int $orderValueCents): PaymentStatus
    {
        return $this->attempt($orderId, $orderValueCents === null ? null : self::driverShare($orderValueCents));
    }

    public function retryPending(int $minSecondsSinceLastAttempt = 0): array
    {
        $results = [];

        foreach ($this->payments->pendingForRetry($minSecondsSinceLastAttempt) as $payment) {
            // Usa o valor já calculado na 1ª tentativa: o retry não depende do módulo Orders.
            $results[$payment->order_id] = $this->attempt($payment->order_id, $payment->amount_cents);
        }

        return $results;
    }

    /**
     * Núcleo do pagamento em 3 passos.
     *
     * @param  int|null  $amountCents  valor do motorista; null = ainda não conhecido
     */
    private function attempt(string $orderId, ?int $amountCents): PaymentStatus
    {
        // Passo 1 — reserva
        $reservation = $this->payments->transaction(function () use ($orderId, $amountCents) {
            $payment = $this->payments->lockOrCreate($orderId);

            if (! $payment->status->canAttempt()) {
                return $payment->status; // paid, processing, unknown ou failed: não chama o gateway
            }

            if ($amountCents === null) {
                $payment->status = PaymentStatus::AwaitingValue;
                $this->payments->save($payment);

                return PaymentStatus::AwaitingValue;
            }

            if ($payment->attempts >= $this->maxAttempts) {
                $payment->status = PaymentStatus::Failed;
                $this->payments->save($payment);

                return PaymentStatus::Failed;
            }

            $payment->amount_cents = $amountCents;
            $payment->status = PaymentStatus::Processing;
            $payment->attempts++;
            $this->payments->save($payment);

            return [$payment, $this->payments->startAttempt($payment)];
        });

        if ($reservation instanceof PaymentStatus) {
            return $reservation;
        }

        [$payment, $attempt] = $reservation;

        // Passo 2 — chamada externa, fora da transação
        try {
            $this->gateway->pay($orderId, $payment->amount_cents / 100);
        } catch (PaymentFailedException $e) {
            return $this->finish($payment, $attempt, PaymentStatus::Pending, PaymentAttempt::OUTCOME_FAILED, $e->getMessage());
        } catch (Throwable $e) {
            // Timeout ou erro inesperado: não dá para saber se pagou. Retentar poderia pagar 2x.
            Log::warning('driver payment ambiguous', ['order_id' => $orderId, 'error' => $e->getMessage()]);

            return $this->finish($payment, $attempt, PaymentStatus::Unknown, PaymentAttempt::OUTCOME_TIMEOUT, $e->getMessage());
        }

        // Passo 3 — sucesso
        $payment->paid_at = now();

        return $this->finish($payment, $attempt, PaymentStatus::Paid, PaymentAttempt::OUTCOME_PAID, null);
    }

    public function statusFor(string $orderId): ?PaymentStatus
    {
        return $this->payments->findByOrderId($orderId)?->status;
    }

    public function isPaid(string $orderId): bool
    {
        return $this->statusFor($orderId) === PaymentStatus::Paid;
    }

    /** 10% do valor do pedido, em centavos (arredondamento comercial). */
    public static function driverShare(int $orderValueCents): int
    {
        return intdiv($orderValueCents * self::DRIVER_SHARE_PERCENT + 50, 100);
    }

    private function finish(DriverPayment $payment, PaymentAttempt $attempt, PaymentStatus $status, string $outcome, ?string $error): PaymentStatus
    {
        $this->payments->transaction(function () use ($payment, $attempt, $status, $outcome, $error) {
            $payment->status = $status;
            $payment->last_error = $error;
            $this->payments->save($payment);
            $this->payments->finishAttempt($attempt, $outcome, $error);
        });

        return $status;
    }
}
