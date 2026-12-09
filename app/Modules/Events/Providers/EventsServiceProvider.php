<?php

namespace App\Modules\Events\Providers;

use App\Modules\Events\Contracts\EventRepositoryInterface;
use App\Modules\Events\Repositories\EloquentEventRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Ponto único de registro do módulo Events (orquestrador).
 * Depende apenas dos contratos de Orders e Payments.
 */
class EventsServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        EventRepositoryInterface::class => EloquentEventRepository::class,
    ];

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
    }
}
