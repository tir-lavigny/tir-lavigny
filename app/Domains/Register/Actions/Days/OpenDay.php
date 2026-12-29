<?php

namespace App\Domains\Register\Actions\Days;

use App\Domains\Register\Models\OperatingDay;
use Illuminate\Support\Facades\Log;

class OpenDay
{
    public function execute(int $seasonId, string $date): OperatingDay
    {
        $day = OperatingDay::create([
            'date' => $date,
            'started_at' => now(),
            'season_id' => $seasonId,
        ]);

        Log::info('Operating day opened', [
            'operating_day_id' => $day->id,
            'date' => $day->date->toDateString(),
            'season_id' => $day->season_id,
        ]);

        return $day;
    }
}
