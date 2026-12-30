<?php

namespace App\Domains\Register\Rules;

use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * On a field other than the date, checks today.
 */
class DateNotDuplicate implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $request = request();
        $seasonId = $request->input('season_id');

        if (! $seasonId) {
            return;
        }

        $date = $attribute === 'date' ? Carbon::parse($value) : Carbon::today('Europe/Zurich');

        $exists = DB::table('operating_days')
            ->where('season_id', $seasonId)
            ->whereDate('date', $date)
            ->exists();

        if ($exists) {
            $fail('An operating day with this date already exists for this season.');
        }
    }
}
