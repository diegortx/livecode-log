<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Monta um TimelineEvent (DTO do módulo Orders) de forma curta nos testes.
 */
function timelineEvent(
    string $eventId,
    string $orderId,
    string $type,
    string $occurredAt,
    int $arrival,
    ?string $store = null,
    ?int $valueCents = null,
): App\Modules\Orders\Contracts\DTO\TimelineEvent {
    return new App\Modules\Orders\Contracts\DTO\TimelineEvent(
        eventId: $eventId,
        orderId: $orderId,
        status: App\Modules\Orders\Enums\OrderStatus::fromEventType($type),
        occurredAt: new DateTimeImmutable($occurredAt),
        arrivalSequence: $arrival,
        store: $store,
        valueCents: $valueCents,
    );
}

/** Todas as permutações de uma lista (para testar convergência com qualquer ordem de chegada). */
function permutations(array $items): array
{
    if (count($items) <= 1) {
        return [$items];
    }

    $result = [];
    foreach ($items as $i => $item) {
        $rest = $items;
        unset($rest[$i]);
        foreach (permutations(array_values($rest)) as $perm) {
            $result[] = [$item, ...$perm];
        }
    }

    return $result;
}
