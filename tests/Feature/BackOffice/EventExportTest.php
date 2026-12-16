<?php

namespace Tests\Feature\BackOffice;

use App\Models\Event;
use App\Models\EventContent;
use App\Models\Location;
use App\Models\User;
use App\Services\EventExportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;

class EventExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create();
        $this->user->givePermissionTo('access backoffice');
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('bo.events.export', ['year' => 2026]))->assertRedirect(route('login'));
        $this->get(route('bo.events.export-preview', ['year' => 2026]))->assertRedirect(route('login'));
    }

    public function test_users_without_back_office_access_cannot_export(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('bo.events.export', ['year' => 2026]))
            ->assertForbidden();
    }

    public function test_every_column_is_explained_in_the_dialog(): void
    {
        $this->actingAs($this->user)
            ->get(route('bo.events.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where(
                'exportOptions.columnDescriptions',
                fn (Collection $descriptions): bool => $descriptions->filter()->keys()->all() === array_keys(EventExportService::COLUMNS),
            ));
    }

    public function test_year_export_uses_local_day_boundaries(): void
    {
        $this->event('Trop tôt', '2025-12-31 22:59:00');
        $this->event('Premier', '2025-12-31 23:00:00');
        $this->event('Dernier', '2026-12-31 22:59:00');
        $this->event('Trop tard', '2026-12-31 23:00:00');

        $this->assertSame(
            [['Titre'], ['Premier'], ['Dernier']],
            $this->csv(['year' => 2026, 'columns' => ['title']]),
        );
    }

    public function test_custom_period_includes_both_days(): void
    {
        $this->event('Avant', '2026-03-11 22:59:00');
        $this->event('Début', '2026-03-11 23:00:00');
        $this->event('Fin', '2026-07-01 21:59:00');
        $this->event('Après', '2026-07-01 22:00:00');

        $this->assertSame(
            [['Titre'], ['Début'], ['Fin']],
            $this->csv(['from' => '2026-03-12', 'to' => '2026-07-01', 'columns' => ['title']]),
        );
    }

    public function test_columns_follow_the_requested_order_and_custom_columns_come_last(): void
    {
        $location = Location::factory()->create(['name' => 'Stand', 'address' => 'Route 1']);
        $event = $this->event('Tir militaire', '2026-03-12 17:25:00', '2026-03-12 19:00:00', $location);
        EventContent::factory()->create(['event_id' => $event->id, 'body' => "# Infos\n\nVenir **tôt** & à l'heure"]);

        $rows = $this->csv([
            'year' => 2026,
            'columns' => ['title', 'weekday', 'date', 'start_time', 'end_time', 'location', 'address', 'description'],
            'extra_columns' => [['header' => 'Responsable']],
        ]);

        $this->assertSame([
            ['Titre', 'Jour', 'Date', 'Début', 'Fin', 'Lieu', 'Adresse', 'Description', 'Responsable'],
            ['Tir militaire', 'jeudi', '12.03.2026', '18:25', '20:00', 'Stand', 'Route 1', "Infos Venir tôt & à l'heure", ''],
        ], $rows);
    }

    public function test_event_without_end_or_location_is_exported_with_empty_values(): void
    {
        $this->event('Assemblée', '2026-03-12 17:25:00');

        $this->assertSame(
            ['12.03.2026', '18:25', '', 'Assemblée', ''],
            $this->csv(['year' => 2026])[1],
        );
    }

    public function test_excel_contains_real_dates_and_never_formulas(): void
    {
        $this->event('=1+1', '2026-07-01 22:30:00', '2026-07-02 00:00:00');

        [$header, $row] = $this->excel(['year' => 2026, 'columns' => ['title', 'date', 'start_time']]);

        $this->assertSame(['Titre', 'Date', 'Début'], $header->toArray());
        [$title, $date, $time] = $row->toArray();
        $this->assertSame('=1+1', $title);
        $this->assertInstanceOf(DateTimeInterface::class, $date);
        $this->assertSame('2026-07-02 00:00', $date->format('Y-m-d H:i'));
        $xml = $this->excelXml(['year' => 2026, 'columns' => ['title', 'date', 'start_time']], 'xl/worksheets/sheet1.xml');
        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertMatchesRegularExpression('/<c r="C2"[^>]*><v>0\.0208/', $xml);
    }

    public function test_first_matching_rule_colours_the_whole_row_ignoring_case_and_accents(): void
    {
        $this->event('TIR FEDERAL en campagne', '2026-03-01 10:00:00');
        $this->event('Tir militaires', '2026-03-02 10:00:00');
        $this->event('Assemblée', '2026-03-03 10:00:00');

        $parameters = [
            'year' => 2026,
            'columns' => ['title'],
            'extra_columns' => [['header' => 'Responsable']],
            'color_rules' => [
                ['match' => 'fédéral', 'color' => '#102030'],
                ['match' => 'tir', 'color' => '#c6e0b4'],
            ],
        ];

        $sheet = $this->excelXml($parameters, 'xl/worksheets/sheet1.xml');
        $styles = $this->excelXml($parameters, 'xl/styles.xml');

        $this->assertSame(['FF102030', 'FF102030'], $this->fills($sheet, $styles, 2));
        $this->assertSame(['FFC6E0B4', 'FFC6E0B4'], $this->fills($sheet, $styles, 3));
        $this->assertSame([null], array_values(array_unique($this->fills($sheet, $styles, 4))));
    }

    public function test_preview_counts_titles_in_the_period(): void
    {
        $this->event('Tir militaire', '2026-03-01 10:00:00');
        $this->event('Tir militaire', '2026-04-01 10:00:00');
        $this->event('Assemblée', '2026-05-01 10:00:00');
        $this->event('Ancien', '2025-05-01 10:00:00');

        $this->actingAs($this->user)
            ->getJson(route('bo.events.export-preview', ['year' => 2026]))
            ->assertOk()
            ->assertExactJson([
                'count' => 3,
                'titles' => [
                    ['title' => 'Assemblée', 'count' => 1],
                    ['title' => 'Tir militaire', 'count' => 2],
                ],
            ]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    #[DataProvider('invalidParameters')]
    public function test_invalid_parameters_are_rejected(array $parameters, string $error): void
    {
        $this->actingAs($this->user)
            ->getJson(route('bo.events.export', $parameters))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($error);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidParameters(): array
    {
        return [
            'no period' => [[], 'year'],
            'year and dates' => [['year' => 2026, 'from' => '2026-01-01', 'to' => '2026-02-01'], 'year'],
            'missing end' => [['from' => '2026-01-01'], 'to'],
            'missing start' => [['to' => '2026-01-01'], 'from'],
            'reversed dates' => [['from' => '2026-02-01', 'to' => '2026-01-01'], 'to'],
            'format' => [['year' => 2026, 'format' => 'pdf'], 'format'],
            'column' => [['year' => 2026, 'columns' => ['password']], 'columns.0'],
            'custom column header' => [['year' => 2026, 'extra_columns' => [['header' => '']]], 'extra_columns.0.header'],
            'colour' => [['year' => 2026, 'color_rules' => [['match' => 'Tir', 'color' => 'red']]], 'color_rules.0.color'],
        ];
    }

    private function event(string $title, string $start, ?string $end = null, ?Location $location = null): Event
    {
        return Event::factory()->create([
            'title' => $title,
            'start_datetime' => $start,
            'end_datetime' => $end,
            'location_id' => $location?->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return TestResponse<BinaryFileResponse>
     */
    private function download(array $parameters): TestResponse
    {
        $response = $this->actingAs($this->user)->get(route('bo.events.export', $parameters))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $response;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<int, array<int, string|null>>
     */
    private function csv(array $parameters): array
    {
        $response = $this->download([...$parameters, 'format' => 'csv']);
        $content = (string) file_get_contents($response->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith("\u{FEFF}", $content);

        return array_map(
            fn (string $line): array => str_getcsv($line, escape: ''),
            explode("\n", trim(substr($content, 3))),
        );
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<int, Row>
     */
    private function excel(array $parameters): array
    {
        $reader = new Reader;
        $reader->open($this->download($parameters)->baseResponse->getFile()->getPathname());
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row;
            }
        }

        $reader->close();

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function excelXml(array $parameters, string $entry): string
    {
        $path = $this->download($parameters)->baseResponse->getFile()->getPathname();

        return (string) file_get_contents("zip://{$path}#{$entry}");
    }

    /**
     * Background colour of every cell written in a row.
     *
     * @return array<int, string|null>
     */
    private function fills(string $sheetXml, string $stylesXml, int $rowNumber): array
    {
        $sheet = simplexml_load_string($sheetXml);
        $styles = simplexml_load_string($stylesXml);
        $colors = [];

        foreach ($sheet->sheetData->row[$rowNumber - 1]->c as $cell) {
            $fillId = (int) $styles->cellXfs->xf[(int) $cell['s']]['fillId'];
            $color = $styles->fills->fill[$fillId]->patternFill->fgColor['rgb'] ?? null;
            $colors[] = $color === null ? null : (string) $color;
        }

        return $colors;
    }
}
