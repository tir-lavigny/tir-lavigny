<?php

namespace App\Http\Controllers\BackOffice\Register;

use App\Domains\Register\Models\Season;
use App\Domains\Stock\Services\StockReport;
use App\Http\Controllers\Controller;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly StockReport $stockReport,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:view reports'),
        ];
    }

    public function export(Request $request, Season $season): StreamedResponse
    {
        $detail = $request->input('detail', 'balance');

        $fileName = 'rapport-saison-'.Str::slug($season->name).'-'.$detail.'.xlsx';

        return match ($detail) {
            'tickets' => $this->streamExcel($season, $fileName, 'tickets'),
            'items' => $this->streamExcel($season, $fileName, 'items'),
            'stock' => $this->streamExcel($season, $fileName, 'stock'),
            'stock-movements' => $this->streamExcel($season, $fileName, 'stock-movements'),
            default => $this->streamExcel($season, $fileName, 'balance'),
        };
    }

    private function streamExcel(Season $season, string $fileName, string $detail): StreamedResponse
    {
        $writer = SimpleExcelWriter::streamDownload($fileName);

        foreach ($this->getRows($season, $detail) as $row) {
            $writer->addRow($row);
        }

        return $writer->toBrowser();
    }

    /**
     * @return iterable<array<string, int|string>>
     */
    public function getRows(Season $season, string $detail): iterable
    {
        return match ($detail) {
            'tickets' => $this->ticketRows($season),
            'items' => $this->itemRows($season),
            'stock' => $this->stockReport->levelRows($season->start_date, $season->end_date),
            'stock-movements' => $this->stockReport->movementRows($season->start_date, $season->end_date),
            default => $this->balanceRows($season),
        };
    }

    /** @return iterable<array<string, int|string>> */
    private function balanceRows(Season $season): iterable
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
    private function ticketRows(Season $season): iterable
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
    private function itemRows(Season $season): iterable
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
