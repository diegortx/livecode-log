<?php

use App\Modules\Payments\Contracts\DriverPaymentServiceInterface;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Exceptions\PaymentFailedException;
use App\Modules\Payments\Gateways\FlakyFakeGateway;
use App\Modules\Payments\Models\DriverPayment;

/** Liga o gateway no container e devolve o service resolvido pelo container (como em produção). */
function retryServiceWith(PaymentGateway $gateway): DriverPaymentServiceInterface
{
    app()->instance(PaymentGateway::class, $gateway);

    return app(DriverPaymentServiceInterface::class);
}

it('[A3] pendentes por erro do gateway viram paid no retry, uma única vez cada', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_ERROR);
    $service = retryServiceWith($gw);

    $service->ensurePayment('PED-100', 15000);
    $service->ensurePayment('PED-300', 20000);
    expect($service->statusFor('PED-100'))->toBe(PaymentStatus::Pending)
        ->and($service->statusFor('PED-300'))->toBe(PaymentStatus::Pending);

    $results = $service->retryPending();

    expect($results)->toBe(['PED-100' => PaymentStatus::Paid, 'PED-300' => PaymentStatus::Paid])
        ->and($gw->paymentsFor('PED-100'))->toBe([15.0])
        ->and($gw->paymentsFor('PED-300'))->toBe([20.0]);
});

it('retry não toca em paid, unknown, processing, failed nem awaiting_value', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_NONE);
    $service = retryServiceWith($gw);

    $rows = [
        'P-PAID' => PaymentStatus::Paid,
        'P-UNKNOWN' => PaymentStatus::Unknown,
        'P-PROCESSING' => PaymentStatus::Processing,
        'P-FAILED' => PaymentStatus::Failed,
    ];
    foreach ($rows as $order => $status) {
        DriverPayment::create(['order_id' => $order, 'status' => $status, 'amount_cents' => 1000, 'attempts' => 1]);
    }
    DriverPayment::create(['order_id' => 'P-AWAITING', 'status' => PaymentStatus::AwaitingValue]);

    expect($service->retryPending())->toBe([])
        ->and($gw->totalCalls())->toBe(0);

    foreach ($rows as $order => $status) {
        expect($service->statusFor($order))->toBe($status);
    }
});

it('rodar o retry várias vezes é idempotente', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_ERROR);
    $service = retryServiceWith($gw);
    $service->ensurePayment('PED-100', 15000);

    $service->retryPending();
    $second = $service->retryPending();
    $third = $service->retryPending();

    expect($second)->toBe([])->and($third)->toBe([])
        ->and($gw->paymentsFor('PED-100'))->toBe([15.0])
        ->and($gw->callsFor('PED-100'))->toBe(2);
});

it('esgotadas as tentativas no retry, vira failed e para de chamar o gateway', function () {
    $gw = new class implements PaymentGateway
    {
        public int $calls = 0;

        public function pay(string $orderId, float $amount): void
        {
            $this->calls++;
            throw new PaymentFailedException('down');
        }
    };
    $service = retryServiceWith($gw); // maxAttempts padrão = 5

    $service->ensurePayment('PED-100', 15000); // tentativa 1
    foreach (range(1, 4) as $_) {
        $service->retryPending(); // tentativas 2..5
    }
    expect($service->statusFor('PED-100'))->toBe(PaymentStatus::Pending);

    expect($service->retryPending())->toBe(['PED-100' => PaymentStatus::Failed])
        ->and($service->retryPending())->toBe([])
        ->and($gw->calls)->toBe(5);
});

it('backoff: respeita o intervalo mínimo desde a última tentativa', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_ERROR);
    $service = retryServiceWith($gw);
    $service->ensurePayment('PED-100', 15000);

    expect($service->retryPending(minSecondsSinceLastAttempt: 60))->toBe([]);

    $this->travel(61)->seconds();

    expect($service->retryPending(minSecondsSinceLastAttempt: 60))->toBe(['PED-100' => PaymentStatus::Paid]);
});

it('comando payments:retry paga os pendentes e é seguro rodar de novo', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_ERROR);
    retryServiceWith($gw)->ensurePayment('PED-100', 15000);

    $this->artisan('payments:retry')
        ->expectsTable(['Pedido', 'Status'], [['PED-100', 'paid']])
        ->assertSuccessful();

    $this->artisan('payments:retry')
        ->expectsOutput('Nenhum pagamento pendente.')
        ->assertSuccessful();

    expect($gw->paymentsFor('PED-100'))->toBe([15.0]);
});
