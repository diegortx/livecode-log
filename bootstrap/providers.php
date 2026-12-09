<?php

use App\Modules\Events\Providers\EventsServiceProvider;
use App\Modules\Orders\Providers\OrdersServiceProvider;
use App\Modules\Payments\Providers\PaymentsServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    OrdersServiceProvider::class,
    PaymentsServiceProvider::class,
    EventsServiceProvider::class,
];
