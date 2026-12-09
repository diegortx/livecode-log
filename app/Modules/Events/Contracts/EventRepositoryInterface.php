<?php

namespace App\Modules\Events\Contracts;

use App\Modules\Events\DTO\EventResult;
use App\Modules\Events\DTO\IncomingEvent;
use App\Modules\Events\Models\WebhookEvent;
use Illuminate\Support\Collection;

interface EventRepositoryInterface
{
    public function findByEventId(string $eventId): ?WebhookEvent;

    /**
     * Grava o evento. Devolve null se o event_id já existir (inclusive em corrida:
     * a UNIQUE do banco é a garantia final).
     */
    public function storeIfNew(IncomingEvent $event): ?WebhookEvent;

    /** @return Collection<int, WebhookEvent> todos os eventos do pedido, em ordem de chegada */
    public function forOrder(string $orderId): Collection;

    public function saveResult(string $eventId, EventResult $result): void;
}
