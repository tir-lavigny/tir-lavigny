<?php

namespace App\Http\Controllers\BackOffice\Register;

use App\Domains\Register\Models\Season;
use App\Domains\Register\Services\SeasonReport;
use App\Domains\Stock\Services\StockReport;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly SeasonReport $seasonReport,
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
            'tickets' => $this->seasonReport->ticketRows($season),
            'items' => $this->seasonReport->itemRows($season),
            'stock' => $this->stockReport->levelRows($season->start_date, $season->end_date),
            'stock-movements' => $this->stockReport->movementRows($season->start_date, $season->end_date),
            default => $this->seasonReport->balanceRows($season),
        };
    }
}
