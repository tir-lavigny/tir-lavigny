<?php

use App\Domains\Catalog\Providers\CatalogServiceProvider;
use App\Domains\Invoicing\Providers\InvoicingServiceProvider;
use App\Domains\MembershipFees\Providers\MembershipFeesServiceProvider;
use App\Domains\Register\Providers\RegisterServiceProvider;
use App\Domains\Stock\Providers\StockServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\TelescopeServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    TelescopeServiceProvider::class,
    CatalogServiceProvider::class,
    StockServiceProvider::class,
    RegisterServiceProvider::class,
    // Before invoicing: on a member deletion, the campaign lines go before the billing customer they refer to.
    MembershipFeesServiceProvider::class,
    InvoicingServiceProvider::class,
];
