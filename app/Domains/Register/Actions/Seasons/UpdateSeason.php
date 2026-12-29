<?php

namespace App\Domains\Register\Actions\Seasons;

use App\Domains\Register\Models\Season;
use App\Domains\Register\Services\SeasonCashLedger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class UpdateSeason
{
    public function __construct(
        private readonly SeasonCashLedger $cashLedger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(Season $season, array $data): void
    {
        $initialBalanceChanged = array_key_exists('initial_balance', $data)
            && Money::toCents($data['initial_balance']) !== $season->initial_balance_cents;

        DB::transaction(function () use ($season, $data, $initialBalanceChanged): void {
            $season->update($data);

            if ($initialBalanceChanged) {
                $this->cashLedger->refreshClosingBalances($season);
            }
        });
    }
}
