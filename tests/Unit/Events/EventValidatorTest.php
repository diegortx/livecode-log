<?php

use App\Modules\Events\DTO\EventResult;
use App\Modules\Events\DTO\IncomingEvent;
use App\Modules\Events\Enums\EventOutcome;
use App\Modules\Events\Validation\EventValidator;

function validEvent(array $override = []): array
{
    return array_replace([
        'event_id' => 'evt-001',
        'order_id' => 'PED-100',
        'type' => 'created',
        'occurred_at' => '2026-11-26T09:00:00Z',
        'payload' => ['store' => 'Loja A', 'value' => 150.00],
    ], $override);
}

it('aceita o created do enunciado e converte o valor para centavos', function () {
    $e = (new EventValidator)->validate(validEvent());

    expect($e)->toBeInstanceOf(IncomingEvent::class)
        ->and($e->eventId)->toBe('evt-001')
        ->and($e->orderId)->toBe('PED-100')
        ->and($e->type)->toBe('created')
        ->and($e->store)->toBe('Loja A')
        ->and($e->valueCents)->toBe(15000)
        ->and($e->occurredAt->format(DATE_ATOM))->toBe('2026-11-26T09:00:00+00:00');
});

it('aceita eventos sem payload de valor (ex.: delivered com payload vazio)', function () {
    $e = (new EventValidator)->validate(validEvent(['type' => 'delivered', 'payload' => []]));

    expect($e)->toBeInstanceOf(IncomingEvent::class)
        ->and($e->valueCents)->toBeNull()
        ->and($e->store)->toBeNull();
});

it('converte valores sem erro de ponto flutuante', function (mixed $value, int $cents) {
    $e = (new EventValidator)->validate(validEvent(['payload' => ['value' => $value]]));

    expect($e->valueCents)->toBe($cents);
})->with([
    [150.00, 15000],
    [80, 8000],
    [0.1 + 0.2, 30],
    [19.99, 1999],
    ['200.00', 20000],
]);

it('marca como error os eventos inválidos, com o motivo', function (mixed $raw, string $detail) {
    $r = (new EventValidator)->validate($raw);

    expect($r)->toBeInstanceOf(EventResult::class)
        ->and($r->outcome)->toBe(EventOutcome::Error)
        ->and($r->reason)->toBe('invalid_event')
        ->and($r->notes[0])->toContain($detail);
})->with([
    'não é objeto' => ['texto', 'must be an object'],
    'sem event_id' => [validEvent(['event_id' => null]), 'event_id is required'],
    'event_id vazio' => [validEvent(['event_id' => '  ']), 'event_id is required'],
    'sem order_id' => [validEvent(['order_id' => '']), 'order_id is required'],
    'tipo desconhecido' => [validEvent(['type' => 'refunded']), 'unknown type: refunded'],
    'tipo none (interno)' => [validEvent(['type' => 'none']), 'unknown type: none'],
    'data inválida' => [validEvent(['occurred_at' => 'ontem à tarde']), 'occurred_at'],
    'sem data' => [validEvent(['occurred_at' => null]), 'occurred_at'],
    'payload não é objeto' => [validEvent(['payload' => 'x']), 'payload must be an object'],
    'created sem value' => [validEvent(['payload' => ['store' => 'Loja A']]), 'created requires numeric payload.value'],
    'created com value texto' => [validEvent(['payload' => ['value' => 'abc']]), 'created requires numeric payload.value'],
    'created com value negativo' => [validEvent(['payload' => ['value' => -1]]), 'must be >= 0'],
]);

it('mantém event_id e order_id no erro quando disponíveis (rastreabilidade)', function () {
    $r = (new EventValidator)->validate(validEvent(['type' => 'refunded']));

    expect($r->eventId)->toBe('evt-001')->and($r->orderId)->toBe('PED-100');
});
