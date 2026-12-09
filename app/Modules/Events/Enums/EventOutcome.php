<?php

namespace App\Modules\Events\Enums;

/** O que aconteceu com cada evento recebido (requisito 4 do enunciado). */
enum EventOutcome: string
{
    case Applied = 'applied';
    case Ignored = 'ignored';
    /** Só para evento inválido [A6]. Falha de pagamento NÃO é erro do evento. */
    case Error = 'error';
}
