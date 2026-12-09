<?php

use App\Modules\Events\Providers\EventsServiceProvider;
use App\Modules\Orders\Providers\OrdersServiceProvider;
use App\Modules\Payments\Providers\PaymentsServiceProvider;
use Illuminate\Support\Facades\DB;

it('registra o provider de cada módulo', function (string $provider) {
    expect(app()->getProviders($provider))->not->toBeEmpty();
})->with([
    'Orders' => OrdersServiceProvider::class,
    'Payments' => PaymentsServiceProvider::class,
    'Events' => EventsServiceProvider::class,
]);

it('registra o diretório de migrations de cada módulo', function (string $module) {
    $paths = array_map('realpath', app('migrator')->paths());

    expect($paths)->toContain(realpath(app_path("Modules/{$module}/Database/Migrations")));
})->with(['Orders', 'Payments', 'Events']);

it('roda as migrations no banco de teste (RefreshDatabase)', function () {
    expect(DB::connection()->getDriverName())->toBe('sqlite')
        ->and(DB::getSchemaBuilder()->hasTable('migrations'))->toBeTrue();
});
