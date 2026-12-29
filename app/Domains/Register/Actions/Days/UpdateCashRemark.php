<?php

namespace App\Domains\Register\Actions\Days;

use App\Domains\Register\Models\OperatingDay;
use Illuminate\Support\Facades\Log;

class UpdateCashRemark
{
    public function execute(OperatingDay $day, ?string $cashRemark): void
    {
        $day->update(['cash_remark' => $cashRemark]);

        Log::info('Operating day cash remark updated', [
            'operating_day_id' => $day->id,
            'cash_remark_present' => filled($day->cash_remark),
        ]);
    }
}
