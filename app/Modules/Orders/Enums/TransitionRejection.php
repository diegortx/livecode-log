<?php

namespace App\Modules\Orders\Enums;

/** Motivo pelo qual um evento não alterou o status do pedido. */
enum TransitionRejection: string
{
    /** Pedido já está em estado final (delivered/cancelled). */
    case TerminalState = 'terminal_state';

    /** Transição para trás ou para o mesmo status. */
    case InvalidTransition = 'invalid_transition';

    /** Pagamento do motorista já foi feito: delivered fica travado [A9]. */
    case AlreadyPaid = 'already_paid';
}
