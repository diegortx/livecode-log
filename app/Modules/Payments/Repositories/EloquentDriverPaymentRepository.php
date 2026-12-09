<?php

namespace App\Modules\Payments\Repositories;

use App\Modules\Payments\Contracts\DriverPaymentRepositoryInterface;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\DriverPayment;
use App\Modules\Payments\Models\PaymentAttempt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class EloquentDriverPaymentRepository implements DriverPaymentRepositoryInterface
{
    public function findByOrderId(string $orderId): ?DriverPayment
    {
        return DriverPayment::where('order_id', $orderId)->first();
    }

    public function lockOrCreate(string $orderId): DriverPayment
    {
        $payment = DriverPayment::where('order_id', $orderId)->lockForUpdate()->first();

        if ($payment !== null) {
            return $payment;
        }

        try {
            return DriverPayment::create(['order_id' => $orderId]);
        } catch (UniqueConstraintViolationException) {
            // Outro processo criou entre o SELECT e o INSERT: a UNIQUE garante 1 registro.
            return DriverPayment::where('order_id', $orderId)->lockForUpdate()->firstOrFail();
        }
    }

    public function save(DriverPayment $payment): void
    {
        $payment->save();
    }

    public function pendingForRetry(int $minSeconds = 0): iterable
    {
        return DriverPayment::where('status', PaymentStatus::Pending)
            ->whereNotNull('amount_cents')
            ->where('updated_at', '<=', now()->subSeconds($minSeconds))
            ->orderBy('id')
            ->lazyById(500); // não carrega tudo na memória
    }

    public function startAttempt(DriverPayment $payment): PaymentAttempt
    {
        return PaymentAttempt::create([
            'driver_payment_id' => $payment->id,
            'attempt_number' => $payment->attempts,
            'amount_cents' => $payment->amount_cents,
            'started_at' => now(),
        ]);
    }

    public function finishAttempt(PaymentAttempt $attempt, string $outcome, ?string $error = null): void
    {
        $attempt->update([
            'finished_at' => now(),
            'outcome' => $outcome,
            'error' => $error,
        ]);
    }

    public function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }
}
