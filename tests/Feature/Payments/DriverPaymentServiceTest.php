<?php

use App\Modules\Payments\Contracts\DriverPaymentRepositoryInterface;
use App\Modules\Payments\Contracts\DriverPaymentServiceInterface;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Exceptions\PaymentFailedException;
use App\Modules\Payments\Gateways\FlakyFakeGateway;
use App\Modules\Payments\Models\DriverPayment;
use App\Modules\Payments\Models\PaymentAttempt;
use App\Modules\Payments\Services\DriverPaymentService;

/** Liga um gateway específico no container e devolve o service já com ele. */
function paymentsWith(PaymentGateway $gateway, int $maxAttempts = 5): DriverPaymentService
{
    app()->instance(PaymentGateway::class, $gateway);

    return new DriverPaymentService(app(DriverPaymentRepositoryInterface::class), $gateway, $maxAttempts);
}

it('resolve os contratos do módulo Payments pelo container', function () {
    expect(app(PaymentGateway::class))->toBeInstanceOf(FlakyFakeGateway::class)
        ->and(app(DriverPaymentServiceInterface::class))->toBeInstanceOf(DriverPaymentService::class);
});

it('paga 10% do pedido: R$15,00 para PED-100 e R$20,00 para PED-300', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_NONE);
    $service = paymentsWith($gw);

    expect($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Paid)
        ->and($service->ensurePayment('PED-300', 20000))->toBe(PaymentStatus::Paid)
        ->and($gw->paymentsFor('PED-100'))->toBe([15.0])
        ->and($gw->paymentsFor('PED-300'))->toBe([20.0]);

    $p = DriverPayment::where('order_id', 'PED-100')->sole();
    expect($p->amount_cents)->toBe(1500)->and($p->paid_at)->not->toBeNull()->and($p->attempts)->toBe(1);
});

it('chamar de novo com pagamento feito NÃO chama o gateway (idempotente)', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_NONE);
    $service = paymentsWith($gw);

    foreach (range(1, 5) as $_) {
        expect($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Paid);
    }

    expect($gw->callsFor('PED-100'))->toBe(1)
        ->and(DriverPayment::count())->toBe(1)
        ->and($service->isPaid('PED-100'))->toBeTrue();
});

it('gateway com erro: fica pending, não perde o pagamento, e a retentativa paga uma única vez', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_ERROR);
    $service = paymentsWith($gw);

    expect($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Pending);

    $p = DriverPayment::where('order_id', 'PED-100')->sole();
    expect($p->status)->toBe(PaymentStatus::Pending)
        ->and($p->last_error)->toContain('gateway error')
        ->and($gw->paymentsFor('PED-100'))->toBe([]);

    expect($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Paid)
        ->and($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Paid)
        ->and($gw->paymentsFor('PED-100'))->toBe([15.0])
        ->and($gw->callsFor('PED-100'))->toBe(2);

    // trilha de auditoria: 1 falha + 1 sucesso
    $log = PaymentAttempt::orderBy('attempt_number')->get();
    expect($log->pluck('outcome')->all())->toBe(['failed', 'paid'])
        ->and($log->pluck('attempt_number')->all())->toBe([1, 2])
        ->and($log->every(fn ($a) => $a->finished_at !== null && $a->amount_cents === 1500))->toBeTrue()
        ->and(DriverPayment::where('order_id', 'PED-100')->sole()->last_error)->toBeNull();
});

it('[A1] timeout vira unknown e NÃO retenta sozinho (evita pagar 2x)', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_TIMEOUT);
    $service = paymentsWith($gw);

    expect($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Unknown);
    expect($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Unknown);

    // O gateway pagou na 1ª chamada; se tivéssemos retentado, seriam 2 pagamentos.
    expect($gw->paymentsFor('PED-100'))->toBe([15.0])
        ->and($gw->callsFor('PED-100'))->toBe(1)
        ->and(PaymentAttempt::sole()->outcome)->toBe('timeout');
});

it('erro inesperado do gateway também é tratado como ambíguo (unknown)', function () {
    $gw = new class implements PaymentGateway
    {
        public function pay(string $orderId, float $amount): void
        {
            throw new RuntimeException('connection reset');
        }
    };

    expect(paymentsWith($gw)->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Unknown);
});

it('pagamento em processing (outro processo chamando o gateway) não é chamado de novo', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_NONE);
    $service = paymentsWith($gw);
    DriverPayment::create(['order_id' => 'PED-100', 'status' => PaymentStatus::Processing, 'amount_cents' => 1500, 'attempts' => 1]);

    expect($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Processing)
        ->and($gw->totalCalls())->toBe(0);
});

it('[A2] sem valor fica awaiting_value e paga quando o valor chega (PED-300)', function () {
    $gw = new FlakyFakeGateway(FlakyFakeGateway::MODE_NONE);
    $service = paymentsWith($gw);

    expect($service->ensurePayment('PED-300', null))->toBe(PaymentStatus::AwaitingValue)
        ->and($gw->totalCalls())->toBe(0)
        ->and(DriverPayment::where('order_id', 'PED-300')->sole()->amount_cents)->toBeNull();

    expect($service->ensurePayment('PED-300', 20000))->toBe(PaymentStatus::Paid)
        ->and($gw->paymentsFor('PED-300'))->toBe([20.0]);
});

it('esgotadas as tentativas, o pagamento vira failed e para de chamar o gateway', function () {
    $gw = new class implements PaymentGateway
    {
        public int $calls = 0;

        public function pay(string $orderId, float $amount): void
        {
            $this->calls++;
            throw new PaymentFailedException('always down');
        }
    };
    $service = paymentsWith($gw, maxAttempts: 2);

    expect($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Pending)
        ->and($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Pending)
        ->and($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Failed)
        ->and($service->ensurePayment('PED-100', 15000))->toBe(PaymentStatus::Failed)
        ->and($gw->calls)->toBe(2);
});

it('statusFor devolve null para pedido sem pagamento', function () {
    $service = paymentsWith(new FlakyFakeGateway);

    expect($service->statusFor('PED-404'))->toBeNull()
        ->and($service->isPaid('PED-404'))->toBeFalse();
});
