<?php

use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Exceptions\PaymentFailedException;
use App\Modules\Payments\Exceptions\PaymentTimeoutException;
use App\Modules\Payments\Gateways\FlakyFakeGateway;
use App\Modules\Payments\Services\DriverPaymentService;

it('calcula 10% do pedido em centavos', function (int $orderCents, int $driverCents) {
    expect(DriverPaymentService::driverShare($orderCents))->toBe($driverCents);
})->with([
    'PED-100: R$150,00 -> R$15,00' => [15000, 1500],
    'PED-300: R$200,00 -> R$20,00' => [20000, 2000],
    'PED-200: R$80,00 -> R$8,00' => [8000, 800],
    'arredonda meio centavo para cima: R$0,05 -> R$0,01' => [5, 1],
    'arredonda para baixo: R$0,04 -> R$0,00' => [4, 0],
    'R$19,99 -> R$2,00' => [1999, 200],
]);

it('só pending e awaiting_value permitem tentar pagar', function (PaymentStatus $s, bool $can) {
    expect($s->canAttempt())->toBe($can);
})->with([
    [PaymentStatus::AwaitingValue, true],
    [PaymentStatus::Pending, true],
    [PaymentStatus::Processing, false],
    [PaymentStatus::Paid, false],
    [PaymentStatus::Unknown, false],
    [PaymentStatus::Failed, false],
]);

it('gateway falso (modo erro) falha na 1ª chamada de cada pedido sem pagar e funciona depois', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_ERROR);

    expect(fn () => $gw->pay('PED-100', 15.0))->toThrow(PaymentFailedException::class);
    expect($gw->paymentsFor('PED-100'))->toBe([]);

    $gw->pay('PED-100', 15.0);
    expect($gw->paymentsFor('PED-100'))->toBe([15.0]);

    // outro pedido tem sua própria 1ª falha
    expect(fn () => $gw->pay('PED-300', 20.0))->toThrow(PaymentFailedException::class);
    expect($gw->callsFor('PED-300'))->toBe(1)->and($gw->totalCalls())->toBe(3);
});

it('gateway falso (modo timeout) PAGA na 1ª chamada mas a resposta se perde', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_TIMEOUT);

    expect(fn () => $gw->pay('PED-100', 15.0))->toThrow(PaymentTimeoutException::class);
    expect($gw->paymentsFor('PED-100'))->toBe([15.0]); // dinheiro saiu!
});
