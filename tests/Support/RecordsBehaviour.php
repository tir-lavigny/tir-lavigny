<?php

namespace Tests\Support;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;

/**
 * Records everything a request does (response, database rows, logs, emails) and compares it with a stored recording.
 * A difference means that users, the POS or the stored data would see a change. After an intended change, write the
 * recordings again with UPDATE_RECORDINGS=1 and review their diff.
 */
trait RecordsBehaviour
{
    /** @var array<int, array{level: string, message: string, context: mixed}> */
    private array $loggedMessages = [];

    /** @var array<string, true> */
    private array $visitedRoutes = [];

    private function startRecording(): void
    {
        config(['logging.default' => 'null']);
        Event::listen(function (MessageLogged $log): void {
            $this->loggedMessages[] = ['level' => $log->level, 'message' => $log->message, 'context' => $this->plain($log->context)];
        });
    }

    /**
     * @param  array<int, string>  $tables
     * @param  Closure(): TestResponse<Response>  $request
     * @return array<string, mixed>
     */
    private function recordRequest(array $tables, Closure $request): array
    {
        $before = $this->rowsOf($tables);
        $this->loggedMessages = [];
        Mail::getSymfonyTransport()->flush();

        $response = $request();

        return [
            'response' => $this->describeResponse($response),
            'database' => $this->changedRows($before, $this->rowsOf($tables)),
            'logs' => $this->loggedMessages,
            'emails' => Mail::getSymfonyTransport()->messages()->map(fn ($sent): array => $this->describeEmail($sent->getOriginalMessage()))->all(),
        ];
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    private function describeResponse(TestResponse $response): array
    {
        $this->visitedRoutes[(string) request()->route()?->getName()] = true;
        $description = ['status' => $response->getStatusCode()];

        if ($response->isRedirection()) {
            return $description + [
                'location' => $response->headers->get('Location'),
                'flash' => Arr::only(session()->all(), ['success', 'error', 'warning']),
                'validation' => session('errors')['default']['messages'] ?? [],
            ];
        }

        if ($response->headers->get('Content-Type') === 'application/json') {
            return $description + ['json' => $this->plain($response->json())];
        }

        $view = method_exists($response->baseResponse, 'getOriginalContent') ? $response->baseResponse->getOriginalContent() : null;

        if (! $view instanceof View || ! array_key_exists('page', $view->getData())) {
            $exception = $response->exceptions->last() ?? $response->baseResponse->exception ?? null;

            return $description + ['exception' => $exception ? class_basename($exception).': '.$exception->getMessage() : null];
        }

        $page = $this->plain($view->getData()['page']);
        $shared = ['errors', 'name', 'quote', 'auth', 'ziggy', 'sidebarOpen', 'features', 'head', 'flash'];

        return $description + ['component' => $page['component'], 'props' => Arr::except($page['props'], $shared)];
    }

    /** @return array<string, mixed> */
    private function describeEmail(Email $email): array
    {
        $text = strip_tags((string) preg_replace('~<(style|head)\b.*?</\1>~s', '', (string) $email->getHtmlBody()));

        return [
            'to' => array_map(fn ($address): string => $address->getAddress(), $email->getTo()),
            'subject' => $email->getSubject(),
            'text' => array_values(array_filter(array_map(trim(...), explode("\n", html_entity_decode($text))))),
        ];
    }

    /**
     * @param  array<int, string>  $tables
     * @return array<string, array<int|string, array<string, mixed>>>
     */
    private function rowsOf(array $tables): array
    {
        return collect($tables)->mapWithKeys(fn (string $table): array => [
            $table => DB::table($table)->get()
                ->keyBy(fn (object $row): string => (string) ($row->id ?? "{$row->product_id}-{$row->child_product_id}"))
                ->sortKeys(SORT_NATURAL)
                ->map(fn (object $row): array => $this->normalizeRow((array) $row))
                ->all(),
        ])->all();
    }

    /**
     * SQLite and MariaDB return dates and decimals in different formats.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeRow(array $row): array
    {
        foreach ($row as $column => $value) {
            $row[$column] = match (true) {
                $value === null => null,
                in_array($column, ['date', 'start_date', 'end_date', 'occurred_at'], true) => substr((string) $value, 0, 10),
                $column === 'discount_percent' => number_format((float) $value, 2, '.', ''),
                $column === 'changes' => json_decode((string) $value, true),
                default => $value,
            };
        }

        return $row;
    }

    /**
     * @param  array<string, array<int|string, array<string, mixed>>>  $before
     * @param  array<string, array<int|string, array<string, mixed>>>  $after
     * @return array<string, array<string, mixed>>
     */
    private function changedRows(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $table => $rows) {
            $updated = [];

            foreach (array_intersect_key($rows, $before[$table]) as $id => $row) {
                foreach ($row as $column => $value) {
                    if ($value !== $before[$table][$id][$column]) {
                        $updated[$id][$column] = ['from' => $before[$table][$id][$column], 'to' => $value];
                    }
                }
            }

            $changes[$table] = array_filter([
                'inserted' => array_values(array_diff_key($rows, $before[$table])),
                'updated' => $updated,
                'deleted' => array_keys(array_diff_key($before[$table], $rows)),
            ]);
        }

        return array_filter($changes);
    }

    private function plain(mixed $value): mixed
    {
        return json_decode((string) json_encode($value, JSON_PRESERVE_ZERO_FRACTION), true);
    }

    /** The order of the fields of a JSON object means nothing to the pages and the POS, unlike the order of a list. */
    private function withSortedKeys(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map($this->withSortedKeys(...), $value);
    }

    private function assertMatchesRecording(string $name, mixed $actual): void
    {
        $path = base_path("tests/Fixtures/RegisterStock/{$name}.json");
        $json = json_encode($this->withSortedKeys($this->plain($actual)), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)."\n";
        $json = str_replace((string) config('app.url'), '{site}', $json);

        if (env('UPDATE_RECORDINGS') === '1') {
            @mkdir(dirname($path), recursive: true);
            file_put_contents($path, $json);
        }

        $this->assertFileExists($path, 'Create the missing recording with UPDATE_RECORDINGS=1.');
        $this->assertSame((string) file_get_contents($path), $json, "The recorded behaviour \"{$name}\" changed.");
    }
}
