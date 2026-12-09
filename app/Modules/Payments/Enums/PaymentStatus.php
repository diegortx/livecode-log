<?php

namespace App\Modules\Payments\Enums;

/**
 * Ciclo do pagamento ao motorista [A1]:
 *
 *   awaiting_value -> pending -> processing -> paid
 *                        ^           |
 *                        +--(erro)---+--(timeout)--> unknown (reconciliação manual)
 *   pending com tentativas esgotadas -> failed
 */
enum PaymentStatus: string
{
    /** Pedido entregue, mas o `created` (com o valor) ainda não chegou. */
    case AwaitingValue = 'awaiting_value';
    /** Pronto para chamar o gateway (nunca tentou, ou falhou com erro explícito). */
    case Pending = 'pending';
    /** Reservado por um processo que está chamando o gateway agora. */
    case Processing = 'processing';
    case Paid = 'paid';
    /** Resultado ambíguo (timeout): pode ter pago. Não retenta sozinho. */
    case Unknown = 'unknown';
    /** Esgotou as tentativas. */
    case Failed = 'failed';

    /** Estados em que ensurePayment pode chamar o gateway. */
    public function canAttempt(): bool
    {
        return $this === self::Pending || $this === self::AwaitingValue;
    }
}
