<?php

namespace App\Domains\Register\Actions\CashMovements;

use App\Domains\Register\Models\CashMovement;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Services\SeasonCashLedger;
use Illuminate\Support\Facades\DB;

class CreateCashMovement
{
    public function __construct(
        private readonly SeasonCashLedger $cashLedger,
    ) {}

    /**
     * @param  array{amount_cents: int, occurred_at: string, remark: string|null}  $data
     */
    public function execute(Season $season, array $data): CashMovement
    {
        return DB::transaction(function () use ($season, $data): CashMovement {
            $cashMovement = $season->cashMovements()->create($data);
            $this->cashLedger->refreshClosingBalances($season);

            return $cashMovement;
        });
    }
}
