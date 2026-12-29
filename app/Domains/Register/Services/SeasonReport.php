<?php

namespace App\Domains\Register\Services;

use App\Domains\Register\Models\Season;
use App\Support\Money;

/**
 * Rows of the season exports.
 */
class SeasonReport
{
    /** @return iterable<array<string, int|string>> */
    public function balanceRows(Season $season): iterable
    {
        $days = $season->operatingDays()->orderBy('date')->get();

        foreach ($days as $day) {
            yield [
                'Date' => $day->date->format('d.m.Y'),
                'Total Espèces' => number_format(Money::toFloat($day->total_cash_cents), 2, ',', '.'),
                'Total Twint' => number_format(Money::toFloat($day->total_twint_cents), 2, ',', '.'),
                'Solde Clôture' => $day->closing_balance !== null
                    ? number_format($day->closing_balance, 2, ',', '.')
                    : '',
            ];
        }
    }

    /** @return iterable<array<string, int|string>> */
    public function ticketRows(Season $season): iterable
    {
        $days = $season->operatingDays()
            ->with(['tickets'])
            ->orderBy('date')
            ->get();

        foreach ($days as $day) {
            foreach ($day->tickets as $ticket) {
                yield [
                    'Date' => $day->date->format('d.m.Y'),
                    '# Ticket' => $ticket->id,
                    'Vendu à' => $ticket->sold_at->setTimezone('Europe/Zurich')->format('H:i'),
                    'Paiement' => $ticket->payment_method === 'cash' ? 'Espèces' : 'TWINT',
                    'Total' => number_format(Money::toFloat($ticket->total_cents), 2, ',', '.'),
                ];
            }
        }
    }

    /** @return iterable<array<string, int|string>> */
    public function itemRows(Season $season): iterable
    {
        $days = $season->operatingDays()
            ->with(['tickets.ticketItems.product', 'tickets.ticketItems.voucher'])
            ->orderBy('date')
            ->get();

        foreach ($days as $day) {
            foreach ($day->tickets as $ticket) {
                foreach ($ticket->ticketItems as $item) {
                    $discountCents = 0;
                    if ($item->voucher) {
                        if ($item->voucher->discount_percent !== null) {
                            $discountCents = Money::percentOf((int) $item->unit_price_cents, $item->voucher->discount_percent);
                        } else {
                            $discountCents = (int) $item->voucher->discount_fixed_cents;
                        }
                    }

                    yield [
                        'Date' => $day->date->format('d.m.Y'),
                        '# Ticket' => $ticket->id,
                        'Produit' => $item->product->name,
                        'Quantité' => $item->quantity,
                        'Prix Unitaire' => number_format(Money::toFloat($item->unit_price_cents), 2, ',', '.'),
                        'Sous-total' => number_format(Money::toFloat($item->subtotal_cents), 2, ',', '.'),
                        'Réduction' => $discountCents > 0 ? number_format(Money::toFloat($discountCents), 2, ',', '.') : '',
                    ];
                }
            }
        }
    }
}
