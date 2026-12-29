<?php

namespace App\Domains\Register\Actions\CashMovements;

use App\Domains\Register\Models\CashMovement;
use App\Domains\Register\Services\SeasonCashLedger;
use Illuminate\Support\Facades\DB;

class DeleteCashMovement
{
    public function __construct(
        private readonly SeasonCashLedger $cashLedger,
    ) {}

    public function execute(CashMovement $cashMovement): void
    {
        DB::transaction(function () use ($cashMovement): void {
            $cashMovement->delete();
            $this->cashLedger->refreshClosingBalances($cashMovement->season);
        });
    }
}
