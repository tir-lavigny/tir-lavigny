<?php

namespace App\Domains\Register\Actions\Days;

use App\Domains\Register\Exceptions\OperatingDayNotOpen;
use App\Domains\Register\Models\OperatingDay;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CloseDay
{
    public function execute(OperatingDay $day, ?string $cashRemark): void
    {
        DB::transaction(function () use ($day, $cashRemark): void {
            $day->refreshForUpdate();

            if (! $day->isOpen()) {
                throw OperatingDayNotOpen::for($day);
            }

            $day->recalculateTotals();
            $day->update([
                'closed_at' => now(),
                'closing_balance' => $day->closing_balance,
                'cash_remark' => $cashRemark,
            ]);
        });

        Log::info('Operating day closed', [
            'operating_day_id' => $day->id,
            'season_id' => $day->season_id,
            'date' => $day->date->toDateString(),
            'total_cash' => $day->total_cash,
            'total_twint' => $day->total_twint,
            'closing_balance' => $day->closing_balance,
            'cash_remark_present' => filled($cashRemark),
        ]);
    }
}
