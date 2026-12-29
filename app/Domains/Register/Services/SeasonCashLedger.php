<?php

namespace App\Domains\Register\Services;

use App\Domains\Register\Models\CashMovement;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * Running cash balance of the register over a season.
 *
 * A cash movement dated D counts from the first operating day dated on or
 * after D. Movements dated after the last operating day only affect the
 * end balance.
 */
class SeasonCashLedger
{
    public function endBalance(Season $season): float
    {
        return Money::toFloat($this->balances($season)['end_balance_cents']);
    }

    public function closingBalance(OperatingDay $day): float
    {
        return Money::toFloat($this->closingBalanceCents($day));
    }

    /**
     * @return array{initial_balance: float, sales_total: float, movements_total: float, last_day_balance: float, post_last_day_movements: float, end_balance: float}
     */
    public function summary(Season $season): array
    {
        $balances = $this->balances($season);
        $dayBalancesCents = $balances['day_balances_cents'];
        $lastDayBalanceCents = $dayBalancesCents === [] ? (int) ($season->initial_balance_cents ?? 0) : (int) end($dayBalancesCents);

        return [
            'initial_balance' => Money::toFloat($season->initial_balance_cents ?? 0),
            'sales_total' => Money::toFloat((int) $season->operatingDays()->sum('total_cash_cents')),
            'movements_total' => Money::toFloat((int) $season->cashMovements()->sum('amount_cents')),
            'last_day_balance' => Money::toFloat($lastDayBalanceCents),
            'post_last_day_movements' => Money::toFloat($balances['end_balance_cents'] - $lastDayBalanceCents),
            'end_balance' => Money::toFloat($balances['end_balance_cents']),
        ];
    }

    /**
     * @return array{opening_balance: float, cash_movements: Collection<int, CashMovement>}
     */
    public function dayStatement(OperatingDay $day): array
    {
        $season = $day->season;
        $previousDay = $season->operatingDays()
            ->where('date', '<', $day->date->toDateString())
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->first();

        $cashMovements = $season->cashMovements()
            ->whereDate('occurred_at', '<=', $day->date->toDateString())
            ->when($previousDay, fn ($query) => $query->whereDate('occurred_at', '>', $previousDay->date->toDateString()))
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();

        $closingBalanceCents = $day->closing_balance_cents ?? $this->closingBalanceCents($day);

        return [
            'opening_balance' => Money::toFloat(
                (int) $closingBalanceCents - (int) $day->total_cash_cents - (int) $cashMovements->sum('amount_cents')
            ),
            'cash_movements' => $cashMovements,
        ];
    }

    /**
     * Rewrites the closing balance stored on the closed days.
     */
    public function refreshClosingBalances(Season $season): void
    {
        foreach ($this->balances($season)['day_balances_cents'] as $dayId => $balanceCents) {
            OperatingDay::query()
                ->whereKey($dayId)
                ->whereNotNull('closed_at')
                ->update(['closing_balance_cents' => $balanceCents]);
        }
    }

    private function closingBalanceCents(OperatingDay $day): int
    {
        return $this->balances($day->season)['day_balances_cents'][$day->id]
            ?? (int) ($day->season->initial_balance_cents ?? 0);
    }

    /**
     * @return array{day_balances_cents: array<int, int>, end_balance_cents: int}
     */
    private function balances(Season $season): array
    {
        $days = $season->operatingDays()
            ->orderBy('date')
            ->orderBy('id')
            ->get(['id', 'date', 'total_cash_cents']);

        $movements = $season->cashMovements()
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get(['amount_cents', 'occurred_at']);

        $runningCents = (int) ($season->initial_balance_cents ?? 0);
        $balancesCents = [];
        $index = 0;
        $movementCount = $movements->count();

        foreach ($days as $day) {
            $dayMovementsCents = 0;

            while ($index < $movementCount && $movements[$index]->occurred_at->lte($day->date)) {
                $dayMovementsCents += (int) $movements[$index]->amount_cents;
                $index++;
            }

            $runningCents += (int) $day->total_cash_cents + $dayMovementsCents;
            $balancesCents[$day->id] = $runningCents;
        }

        for (; $index < $movementCount; $index++) {
            $runningCents += (int) $movements[$index]->amount_cents;
        }

        return [
            'day_balances_cents' => $balancesCents,
            'end_balance_cents' => $runningCents,
        ];
    }
}
