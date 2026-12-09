<?php

namespace App\Modules\Payments\Console;

use App\Modules\Payments\Contracts\DriverPaymentServiceInterface;
use Illuminate\Console\Command;

/**
 * Retenta pagamentos `pending` fora do lote (ex.: agendado a cada minuto).
 * Seguro rodar quantas vezes quiser: não toca em paid/unknown/processing.
 */
class RetryPendingPayments extends Command
{
    protected $signature = 'payments:retry {--min-interval=0 : segundos mínimos desde a última tentativa (backoff)}';

    protected $description = 'Retenta pagamentos de motoristas que falharam com erro explícito do gateway';

    public function handle(DriverPaymentServiceInterface $payments): int
    {
        $results = $payments->retryPending((int) $this->option('min-interval'));

        if ($results === []) {
            $this->info('Nenhum pagamento pendente.');

            return self::SUCCESS;
        }

        $this->table(
            ['Pedido', 'Status'],
            collect($results)->map(fn ($status, $orderId) => [$orderId, $status->value])->values()->all(),
        );

        return self::SUCCESS;
    }
}
