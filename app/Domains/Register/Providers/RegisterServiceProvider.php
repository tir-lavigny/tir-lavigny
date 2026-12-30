<?php

namespace App\Domains\Register\Providers;

use App\Domains\Register\Models\CashMovement;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\Voucher;
use App\Domains\Register\Services\MemberVouchers;
use App\Domains\Register\Services\RegisterMemberData;
use App\Services\MemberDataOwnerInterface;
use App\Services\MemberVouchersInterface;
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

    public function register(): void
    {
        $this->app->bind(MemberVouchersInterface::class, MemberVouchers::class);
        $this->app->tag(RegisterMemberData::class, MemberDataOwnerInterface::class);
    }

    public function boot(): void
    {
        Relation::morphMap(self::MORPH_MAP);
    }
}
