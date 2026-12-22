<?php

use App\Domains\Invoicing\Providers\InvoicingServiceProvider;
use App\Domains\MembershipFees\Providers\MembershipFeesServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\TelescopeServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    TelescopeServiceProvider::class,
    InvoicingServiceProvider::class,
    MembershipFeesServiceProvider::class,
];
