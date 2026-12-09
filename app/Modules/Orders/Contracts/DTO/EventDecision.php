<?php

namespace App\Modules\Orders\Contracts\DTO;

use App\Modules\Orders\Enums\TransitionRejection;

/** O que o replay decidiu para um evento específico. */
final readonly class EventDecision
{
    public function __construct(
        public string $eventId,
        public bool $applied,
        public ?TransitionRejection $rejection = null,
        /** Aplicado, mas chegou depois de um evento posterior na linha do tempo [A5]. */
        public bool $outOfOrder = false,
    ) {}
}
