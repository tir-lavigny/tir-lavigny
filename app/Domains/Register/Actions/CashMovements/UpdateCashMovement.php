<?php

namespace App\Domains\Register\Actions\CashMovements;

use App\Domains\Register\Models\CashMovement;
use App\Domains\Register\Services\SeasonCashLedger;
use Illuminate\Support\Facades\DB;

class UpdateCashMovement
{
    public function __construct(
        private readonly SeasonCashLedger $cashLedger,
    ) {}

    /**
     * @param  array{amount_cents: int, occurred_at: string, remark: string|null}  $data
     */
    public function execute(CashMovement $cashMovement, array $data): void
    {
        DB::transaction(function () use ($cashMovement, $data): void {
            $cashMovement->update($data);
            $this->cashLedger->refreshClosingBalances($cashMovement->season);
        });
    }
}
