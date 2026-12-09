<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Exceptions\PaymentFailedException;
use App\Modules\Payments\Exceptions\PaymentTimeoutException;

/**
 * Gateway falso do enunciado: falha na 1ª chamada de cada pedido e funciona da 2ª em diante.
 *
 * Modos da 1ª chamada:
 * - MODE_ERROR:   responde erro e NÃO paga (caso do enunciado);
 * - MODE_TIMEOUT: PAGA, mas a resposta se perde (pior caso: retentar = pagar 2x);
 * - MODE_NONE:    nunca falha.
 *
 * Registra tudo para os testes conferirem quantas vezes cada motorista recebeu.
 */
class FlakyFakeGateway implements PaymentGateway
{
    public const MODE_ERROR = 'error';

    public const MODE_TIMEOUT = 'timeout';

    public const MODE_NONE = 'none';

    /** @var array<string, int> chamadas por pedido */
    private array $calls = [];

    /** @var array<string, float[]> pagamentos efetivamente feitos por pedido */
    private array $payments = [];

    public function __construct(private readonly string $firstCallMode = self::MODE_ERROR) {}

    public function pay(string $orderId, float $amount): void
    {
        $this->calls[$orderId] = ($this->calls[$orderId] ?? 0) + 1;
        $isFirstCall = $this->calls[$orderId] === 1;

        if ($isFirstCall && $this->firstCallMode === self::MODE_ERROR) {
            throw new PaymentFailedException("gateway error for {$orderId}");
        }

        $this->payments[$orderId][] = $amount;

        if ($isFirstCall && $this->firstCallMode === self::MODE_TIMEOUT) {
            throw new PaymentTimeoutException("gateway timeout for {$orderId}");
        }
    }

    public function callsFor(string $orderId): int
    {
        return $this->calls[$orderId] ?? 0;
    }

    /** @return float[] */
    public function paymentsFor(string $orderId): array
    {
        return $this->payments[$orderId] ?? [];
    }

    public function totalCalls(): int
    {
        return array_sum($this->calls);
    }
}
