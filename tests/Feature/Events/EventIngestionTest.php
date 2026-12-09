<?php

use App\Modules\Events\Contracts\EventRepositoryInterface;
use App\Modules\Events\DTO\EventResult;
use App\Modules\Events\Enums\EventOutcome;
use App\Modules\Events\Mappers\TimelineEventMapper;
use App\Modules\Events\Models\WebhookEvent;
use App\Modules\Events\Repositories\EloquentEventRepository;
use App\Modules\Events\Services\EventIngestionService;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Models\Order;
use Illuminate\Database\UniqueConstraintViolationException;

function raw(string $id, string $order, string $type, string $at, array $payload = []): array
{
    return ['event_id' => $id, 'order_id' => $order, 'type' => $type, 'occurred_at' => $at, 'payload' => $payload];
}

beforeEach(function () {
    $this->ingestion = app(EventIngestionService::class);
});

it('resolve o repositório de eventos pelo container', function () {
    expect(app(EventRepositoryInterface::class))->toBeInstanceOf(EloquentEventRepository::class);
});

it('grava um evento novo e devolve o model', function () {
    $stored = $this->ingestion->ingest(raw('evt-001', 'PED-100', 'created', '2026-11-26T09:00:00Z', ['store' => 'Loja A', 'value' => 150.00]));

    expect($stored)->toBeInstanceOf(WebhookEvent::class)
        ->and(WebhookEvent::count())->toBe(1)
        ->and($stored->fresh()->payload)->toBe(['store' => 'Loja A', 'value' => 150]);
});

it('event_id repetido no mesmo lote vira ignored(duplicate) e não é regravado', function () {
    $evt = raw('evt-004', 'PED-100', 'delivered', '2026-11-26T11:00:00Z');

    $first = $this->ingestion->ingest($evt);
    $second = $this->ingestion->ingest($evt);

    expect($first)->toBeInstanceOf(WebhookEvent::class)
        ->and($second)->toBeInstanceOf(EventResult::class)
        ->and($second->outcome)->toBe(EventOutcome::Ignored)
        ->and($second->reason)->toBe('duplicate')
        ->and($second->notes)->toBe([])
        ->and(WebhookEvent::where('event_id', 'evt-004')->count())->toBe(1);
});

it('event_id repetido entre lotes (processador rodando de novo) também é duplicate', function () {
    $lote = [
        raw('evt-010', 'PED-200', 'created', '2026-11-26T10:00:00Z', ['store' => 'Loja B', 'value' => 80.00]),
        raw('evt-011', 'PED-200', 'cancelled', '2026-11-26T10:05:00Z'),
    ];

    foreach ($lote as $e) {
        $this->ingestion->ingest($e);
    }

    // segunda execução: nenhum evento novo
    $results = array_map(fn ($e) => $this->ingestion->ingest($e), $lote);

    expect(collect($results)->every(fn ($r) => $r instanceof EventResult && $r->reason === 'duplicate'))->toBeTrue()
        ->and(WebhookEvent::count())->toBe(2);
});

it('duplicado com conteúdo diferente é sinalizado com payload_mismatch', function () {
    $this->ingestion->ingest(raw('evt-001', 'PED-100', 'created', '2026-11-26T09:00:00Z', ['store' => 'Loja A', 'value' => 150.00]));

    $r = $this->ingestion->ingest(raw('evt-001', 'PED-100', 'created', '2026-11-26T09:00:00Z', ['store' => 'Loja A', 'value' => 999.00]));

    expect($r->reason)->toBe('duplicate')
        ->and($r->notes)->toBe(['payload_mismatch'])
        ->and(WebhookEvent::where('event_id', 'evt-001')->sole()->payload['value'])->toEqual(150);
});

it('evento inválido vira error, não é gravado e não cria pedido', function () {
    $r = $this->ingestion->ingest(raw('evt-x', 'PED-999', 'refunded', '2026-11-26T09:00:00Z'));

    expect($r->outcome)->toBe(EventOutcome::Error)
        ->and(WebhookEvent::count())->toBe(0)
        ->and(Order::count())->toBe(0);
});

it('o banco barra event_id duplicado mesmo se a checagem da aplicação falhar (UNIQUE)', function () {
    WebhookEvent::create(['event_id' => 'evt-1', 'order_id' => 'P', 'type' => 'created', 'occurred_at' => now(), 'payload' => []]);
    WebhookEvent::create(['event_id' => 'evt-1', 'order_id' => 'P', 'type' => 'created', 'occurred_at' => now(), 'payload' => []]);
})->throws(UniqueConstraintViolationException::class);

it('lista os eventos do pedido em ordem de chegada e salva o resultado', function () {
    $repo = app(EventRepositoryInterface::class);
    $this->ingestion->ingest(raw('evt-020', 'PED-300', 'delivered', '2026-11-26T12:00:00Z'));
    $this->ingestion->ingest(raw('evt-021', 'PED-300', 'created', '2026-11-26T08:00:00Z', ['store' => 'Loja C', 'value' => 200.00]));
    $this->ingestion->ingest(raw('evt-001', 'PED-100', 'created', '2026-11-26T09:00:00Z', ['value' => 150.00]));

    expect($repo->forOrder('PED-300')->pluck('event_id')->all())->toBe(['evt-020', 'evt-021']);

    $repo->saveResult('evt-021', new EventResult('evt-021', 'PED-300', EventOutcome::Applied, notes: ['out_of_order']));

    $saved = WebhookEvent::where('event_id', 'evt-021')->sole();
    expect($saved->outcome)->toBe(EventOutcome::Applied)
        ->and($saved->notes)->toBe(['out_of_order'])
        ->and($saved->processed_at)->not->toBeNull();
});

it('converte o model em TimelineEvent do módulo Orders (ordem de chegada = id)', function () {
    $delivered = $this->ingestion->ingest(raw('evt-020', 'PED-300', 'delivered', '2026-11-26T12:00:00Z'));
    $created = $this->ingestion->ingest(raw('evt-021', 'PED-300', 'created', '2026-11-26T08:00:00Z', ['store' => 'Loja C', 'value' => 200.00]));

    $mapper = new TimelineEventMapper;
    $t1 = $mapper->toTimeline($delivered->fresh());
    $t2 = $mapper->toTimeline($created->fresh());

    expect($t1->status)->toBe(OrderStatus::Delivered)
        ->and($t1->valueCents)->toBeNull()
        ->and($t2->status)->toBe(OrderStatus::Created)
        ->and($t2->store)->toBe('Loja C')
        ->and($t2->valueCents)->toBe(20000)
        ->and($t2->occurredAt->format(DATE_ATOM))->toBe('2026-11-26T08:00:00+00:00')
        ->and($t1->arrivalSequence)->toBeLessThan($t2->arrivalSequence);
});
