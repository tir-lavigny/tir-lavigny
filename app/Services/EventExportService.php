<?php

namespace App\Services;

use App\Models\Event;
use App\Traits\BuildsExportColumns;
use App\Traits\ConvertsLocalDatetimes;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;

class EventExportService
{
    use BuildsExportColumns;
    use ConvertsLocalDatetimes;

    public const TIMEZONE = 'Europe/Zurich';

    /**
     * Exportable event columns, keyed by name and labelled for the file header.
     *
     * @var array<string, string>
     */
    public const COLUMNS = [
        'title' => 'Titre',
        'date' => 'Date',
        'weekday' => 'Jour',
        'start_time' => 'Début',
        'end_time' => 'Fin',
        'end_date' => 'Date de fin',
        'location' => 'Lieu',
        'address' => 'Adresse',
        'series' => 'Série',
        'description' => 'Description',
    ];

    /**
     * Help shown next to each column in the export dialog.
     *
     * @var array<string, string>
     */
    public const COLUMN_DESCRIPTIONS = [
        'title' => 'Nom de l\'événement, par exemple « Tir militaire ».',
        'date' => 'Date à laquelle l\'événement commence, par exemple 12.03.2026.',
        'weekday' => 'Jour de la semaine où l\'événement commence, par exemple « jeudi ».',
        'start_time' => 'Heure de début, par exemple 18:25.',
        'end_time' => 'Heure de fin, par exemple 20:00. Vide si l\'événement n\'a pas de fin définie.',
        'end_date' => 'Date à laquelle l\'événement se termine. Utile pour les événements sur plusieurs jours.',
        'location' => 'Nom du lieu de l\'événement. Vide si aucun lieu n\'est défini.',
        'address' => 'Adresse du lieu de l\'événement.',
        'series' => 'Titre de la série d\'événements récurrents. Vide pour un événement isolé.',
        'description' => 'Texte de présentation de l\'événement, sans mise en forme.',
    ];

    /**
     * Columns exported when the request does not select any.
     *
     * @var array<int, string>
     */
    public const DEFAULT_COLUMNS = ['date', 'start_time', 'end_time', 'title', 'location'];

    /**
     * Suggested row colours. The first rule whose text is contained in the title wins.
     *
     * @var array<int, array{match: string, color: string}>
     */
    public const COLOR_PRESETS = [
        ['match' => 'Tir militaire', 'color' => '#C6E0B4'],
        ['match' => 'Tir fédéral en campagne', 'color' => '#BDD7EE'],
        ['match' => 'Tir de clôture', 'color' => '#F8CBAD'],
        ['match' => 'Entraînement', 'color' => '#FFE699'],
        ['match' => 'Pause estivale', 'color' => '#D9D9D9'],
    ];

    /**
     * French day names, keyed by ISO day of the week.
     */
    private const WEEKDAYS = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    /**
     * Excel refuses cells above 32'767 characters.
     */
    private const MAX_DESCRIPTION_LENGTH = 32000;

    /**
     * Events starting between two local days, both included.
     *
     * @return Builder<Event>
     */
    public function eventQuery(string $from, string $to): Builder
    {
        $dayAfter = CarbonImmutable::parse($to)->addDay()->toDateString();

        return Event::query()
            ->where('start_datetime', '>=', $this->localToUtc($from, self::TIMEZONE))
            ->where('start_datetime', '<', $this->localToUtc($dayAfter, self::TIMEZONE))
            ->orderBy('start_datetime')
            ->orderBy('id');
    }

    /**
     * @return Collection<int, array{title: string, count: int}>
     */
    public function titleCounts(string $from, string $to): Collection
    {
        return $this->eventQuery($from, $to)
            ->pluck('title')
            ->countBy()
            ->map(fn (int $count, string|int $title): array => ['title' => (string) $title, 'count' => $count])
            ->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, array{header: string, width?: float|null}>  $extraColumns
     * @return array<int, string>
     */
    public function headers(array $columns, array $extraColumns): array
    {
        return [
            ...array_map(static fn (string $column): string => self::COLUMNS[$column], $columns),
            ...array_column($extraColumns, 'header'),
        ];
    }

    /**
     * @param  iterable<int, Event>  $events
     * @param  array<int, string>  $columns
     * @param  array<int, array{header: string, width?: float|null}>  $extraColumns
     * @return array<int, float>
     */
    public function columnWidths(iterable $events, array $columns, array $extraColumns): array
    {
        $lengths = array_map(mb_strlen(...), $this->headers($columns, $extraColumns));

        foreach ($events as $event) {
            foreach ($columns as $index => $column) {
                $lengths[$index] = max($lengths[$index], mb_strlen($this->value($event, $column)));
            }
        }

        return $this->fitColumnWidths($lengths, $extraColumns);
    }

    /**
     * Row of plain text values, for CSV.
     *
     * @param  array<int, string>  $columns
     */
    public function textRow(Event $event, array $columns, int $extraColumnCount): Row
    {
        $cells = [];

        foreach ($columns as $column) {
            $cells[] = Cell::fromValue($this->value($event, $column), detectFormulas: false);
        }

        for ($index = 0; $index < $extraColumnCount; $index++) {
            $cells[] = Cell::fromValue('');
        }

        return new Row($cells);
    }

    /**
     * Row with real Excel dates and times, coloured as a whole when a colour is given.
     *
     * @param  array<int, string>  $columns
     */
    public function excelRow(Event $event, array $columns, int $extraColumnCount, ?string $color): Row
    {
        $style = $this->rowStyle($color);
        $cells = [];

        foreach ($columns as $column) {
            $cells[] = $this->excelCell($event, $column, $style);
        }

        for ($index = 0; $index < $extraColumnCount; $index++) {
            $cells[] = Cell::fromValue('', $style);
        }

        return new Row($cells);
    }

    /**
     * Colour of the first rule contained in the title, ignoring case and accents.
     *
     * @param  array<int, array{match: string, color: string}>  $rules
     */
    public function colorFor(string $title, array $rules): ?string
    {
        $title = $this->normalize($title);

        foreach ($rules as $rule) {
            $match = $this->normalize($rule['match']);

            if ($match !== '' && str_contains($title, $match)) {
                return $rule['color'];
            }
        }

        return null;
    }

    public function value(Event $event, string $column): string
    {
        $start = $this->toLocal($event->start_datetime);
        $end = $event->end_datetime ? $this->toLocal($event->end_datetime) : null;

        return match ($column) {
            'title' => $event->title,
            'date' => $start->format('d.m.Y'),
            'weekday' => self::WEEKDAYS[$start->dayOfWeekIso],
            'start_time' => $start->format('H:i'),
            'end_time' => $end?->format('H:i') ?? '',
            'end_date' => $end?->format('d.m.Y') ?? '',
            'location' => $event->location->name ?? '',
            'address' => $event->location->address ?? '',
            'series' => $event->eventChain->title ?? '',
            'description' => $this->description($event),
            default => '',
        };
    }

    private function excelCell(Event $event, string $column, Style $style): Cell
    {
        $datetime = match ($column) {
            'date', 'start_time' => $event->start_datetime,
            'end_date', 'end_time' => $event->end_datetime,
            default => null,
        };

        if ($datetime === null) {
            return Cell::fromValue($this->value($event, $column), $style, detectFormulas: false);
        }

        $local = $this->toLocal($datetime);

        // Excel stores a time of day as a fraction of 24 hours.
        return in_array($column, ['start_time', 'end_time'], true)
            ? new NumericCell(($local->hour * 60 + $local->minute) / 1440, $style->withFormat('hh:mm'))
            : Cell::fromValue($local->startOfDay(), $style->withFormat('dd.mm.yyyy'));
    }

    private function rowStyle(?string $color): Style
    {
        $style = new Style;

        if ($color === null) {
            return $style;
        }

        [$red, $green, $blue] = array_map(hexdec(...), str_split(ltrim($color, '#'), 2));
        $style = $style->withBackgroundColor('FF'.Str::upper(ltrim($color, '#')));
        $brightness = ($red * 299 + $green * 587 + $blue * 114) / 1000;

        return $brightness < 128 ? $style->withFontColor(Color::toARGB(Color::WHITE)) : $style;
    }

    private function description(Event $event): string
    {
        $text = html_entity_decode(
            strip_tags(Str::markdown($event->getEffectiveContent() ?? '')),
            ENT_QUOTES | ENT_HTML5,
        );

        return Str::limit(Str::squish($text), self::MAX_DESCRIPTION_LENGTH);
    }

    private function toLocal(CarbonInterface $datetime): CarbonImmutable
    {
        return $datetime->toImmutable()->setTimezone(self::TIMEZONE);
    }

    private function normalize(string $value): string
    {
        return Str::lower(Str::ascii(Str::squish($value)));
    }
}
