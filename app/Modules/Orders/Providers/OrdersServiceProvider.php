<?php

namespace App\Modules\Orders\Providers;

use App\Modules\Orders\Contracts\OrderRepositoryInterface;
use App\Modules\Orders\Contracts\OrderStateServiceInterface;
use App\Modules\Orders\Repositories\EloquentOrderRepository;
use App\Modules\Orders\Services\OrderStateService;
use Illuminate\Support\ServiceProvider;

/**
 * Ponto único de registro do módulo Orders.
 * Bindings de contratos -> implementações entram em $singletons.
 */
class OrdersServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        OrderRepositoryInterface::class => EloquentOrderRepository::class,
        OrderStateServiceInterface::class => OrderStateService::class,
    ];

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
    }
}
