<?php

namespace App\Modules\Payments\Providers;

use App\Modules\Payments\Console\RetryPendingPayments;
use App\Modules\Payments\Contracts\DriverPaymentRepositoryInterface;
use App\Modules\Payments\Contracts\DriverPaymentServiceInterface;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Gateways\FlakyFakeGateway;
use App\Modules\Payments\Repositories\EloquentDriverPaymentRepository;
use App\Modules\Payments\Services\DriverPaymentService;
use Illuminate\Support\ServiceProvider;

/**
 * Ponto único de registro do módulo Payments.
 * Para usar o gateway real basta trocar o binding de PaymentGateway aqui.
 */
class PaymentsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        DriverPaymentRepositoryInterface::class => EloquentDriverPaymentRepository::class,
        PaymentGateway::class => FlakyFakeGateway::class,
        DriverPaymentServiceInterface::class => DriverPaymentService::class,
    ];

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        if ($this->app->runningInConsole()) {
            $this->commands([RetryPendingPayments::class]);
        }
    }
}
