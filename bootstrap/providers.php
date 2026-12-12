<?php

use App\Admin\AdminPanelProvider;
use App\Admin\AdminServiceProvider;
use App\Authorization\AbacServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    AbacServiceProvider::class,
    AdminServiceProvider::class,
    AdminPanelProvider::class,
];
