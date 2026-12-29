<?php

namespace App\Domains\Register\Providers;

use App\Models\CashMovement;
use App\Models\OperatingDay;
use App\Models\Season;
use App\Models\Ticket;
use App\Models\Voucher;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class RegisterServiceProvider extends ServiceProvider
{
    /** Names stored in the production rows: they must not follow a class that moves. */
    private const MORPH_MAP = [
        'App\Models\CashMovement' => CashMovement::class,
        'App\Models\OperatingDay' => OperatingDay::class,
        'App\Models\Season' => Season::class,
        'App\Models\Ticket' => Ticket::class,
        'App\Models\Voucher' => Voucher::class,
    ];

    public function boot(): void
    {
        Relation::morphMap(self::MORPH_MAP);
    }
}
