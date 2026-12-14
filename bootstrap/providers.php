<?php

use App\Providers\AppServiceProvider;
use App\Providers\EventServiceProvider;
use App\Providers\McpOAuthServiceProvider;

return [
    AppServiceProvider::class,
    EventServiceProvider::class,
    McpOAuthServiceProvider::class,
];
