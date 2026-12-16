<?php

namespace App\Http\Controllers\BackOffice;

use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\ExportEventsRequest;
use App\Services\EventExportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class EventExportController extends Controller
{
    private const CONTENT_TYPES = [
        'csv' => 'text/csv; charset=UTF-8',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    public function __construct(
        private readonly EventExportService $eventExportService,
    ) {}

    /**
     * Titles found in the period, so the dialog can show what will be exported and coloured.
     */
    public function preview(ExportEventsRequest $request): JsonResponse
    {
        $period = $request->period();
        $titles = $this->eventExportService->titleCounts($period['from'], $period['to']);

        return response()->json([
            'count' => $titles->sum('count'),
            'titles' => $titles,
        ]);
    }

    public function export(ExportEventsRequest $request): BinaryFileResponse
    {
        /** @var array{format?: string|null, columns?: array<int, string>|null, extra_columns?: array<int, array{header: string, width?: mixed}>|null, color_rules?: array<int, array{match: string, color: string}>|null} $validated */
        $validated = $request->validated();
        $period = $request->period();
        $format = ($validated['format'] ?? null) === 'csv' ? 'csv' : 'xlsx';
        $columns = array_values($validated['columns'] ?? []) ?: EventExportService::DEFAULT_COLUMNS;
        $extraColumns = $this->eventExportService->normalizeExtraColumns($validated['extra_columns'] ?? []);
        $colorRules = $validated['color_rules'] ?? [];

        $events = $this->eventExportService
            ->eventQuery($period['from'], $period['to'])
            ->with(['location', 'eventChain', 'content', 'customContent'])
            ->get();

        $widths = $format === 'xlsx'
            ? $this->eventExportService->columnWidths($events, $columns, $extraColumns)
            : [];

        $path = (string) tempnam(sys_get_temp_dir(), 'event-export-');

        try {
            $writer = SimpleExcelWriter::create(
                file: $path,
                type: $format,
                configureWriter: function (WriterInterface $writer) use ($widths): void {
                    if ($writer instanceof XlsxWriter) {
                        foreach ($widths as $columnIndex => $width) {
                            $writer->getOptions()->setColumnWidth($width, max(1, $columnIndex));
                        }
                    }
                },
                delimiter: $format === 'csv' ? ',' : null,
                shouldAddBom: $format === 'csv',
            );

            $writer->noHeaderRow();
            $writer->setHeaderStyle((new Style)->withFontBold(true));
            $writer->addHeader($this->eventExportService->headers($columns, $extraColumns));

            foreach ($events as $event) {
                $writer->addRow($format === 'xlsx'
                    ? $this->eventExportService->excelRow(
                        $event,
                        $columns,
                        count($extraColumns),
                        $this->eventExportService->colorFor($event->title, $colorRules),
                    )
                    : $this->eventExportService->textRow($event, $columns, count($extraColumns)));
            }

            $writer->close();
        } catch (Throwable $exception) {
            File::delete($path);

            throw $exception;
        }

        $periodName = $request->filled('year')
            ? $request->integer('year')
            : "{$period['from']}_{$period['to']}";

        return response()
            ->download($path, "evenements-{$periodName}.{$format}", ['Content-Type' => self::CONTENT_TYPES[$format]])
            ->deleteFileAfterSend();
    }
}
