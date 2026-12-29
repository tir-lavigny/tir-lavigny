<?php

namespace App\Domains\Register\Actions\Days;

use App\Domains\Register\Models\OperatingDay;
use Illuminate\Support\Facades\Log;

class ReopenDay
{
    public function execute(OperatingDay $day): void
    {
        $day->update(['closed_at' => null, 'closing_balance' => null]);

        Log::warning('Operating day reopened', [
            'operating_day_id' => $day->id,
            'season_id' => $day->season_id,
            'date' => $day->date->toDateString(),
        ]);
    }
}
