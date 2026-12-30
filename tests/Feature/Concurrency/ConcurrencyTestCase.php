<?php

namespace Tests\Feature\Concurrency;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

abstract class ConcurrencyTestCase extends TestCase
{
    use DatabaseTruncation;

    protected function setUpTraits(): array
    {
        $driver = config('database.default');
        $connection = config("database.connections.{$driver}.driver");

        if (! in_array($connection, ['mysql', 'mariadb'], true) || env('RUN_CONCURRENCY_TESTS') !== '1') {
            $this->markTestSkipped('Requires a MariaDB test connection and RUN_CONCURRENCY_TESTS=1.');
        }

        return parent::setUpTraits();
    }

    /**
     * Holds the row lock until every worker is waiting for it, so that they always overlap.
     *
     * @param  array<int, array<int, string>>  $workers  Arguments of each worker process.
     * @param  Closure(): void|null  $meanwhile  Runs in the transaction that holds the lock, once the workers are waiting.
     * @return array<int, string> Sorted outputs: "ok" or the exception message.
     */
    protected function runWhileLocked(Model $row, string $code, array $workers, ?Closure $meanwhile = null): array
    {
        $script = tempnam(sys_get_temp_dir(), 'concurrency-');
        file_put_contents($script, <<<PHP
<?php
require getcwd().'/vendor/autoload.php';
\$app = require getcwd().'/bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

try {
    {$code}
    echo 'ok';
} catch (Throwable \$exception) {
    echo \$exception->getMessage();
}
PHP);

        $processes = array_map(
            fn (array $arguments): Process => new Process([PHP_BINARY, $script, ...$arguments], base_path()),
            $workers,
        );

        try {
            DB::transaction(function () use ($row, $processes, $meanwhile): void {
                $row->newQuery()->lockForUpdate()->findOrFail($row->getKey());

                foreach ($processes as $process) {
                    $process->start();
                }

                $this->waitForLockWaits(count($processes));

                if ($meanwhile !== null) {
                    $meanwhile();
                }
            });

            foreach ($processes as $process) {
                $process->wait();

                $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            }

            $results = array_map(fn (Process $process): string => trim($process->getOutput()), $processes);
            sort($results);

            return $results;
        } finally {
            foreach ($processes as $process) {
                $process->stop(0);
            }

            @unlink($script);
        }
    }

    private function waitForLockWaits(int $expected): void
    {
        $deadline = microtime(true) + 30;

        do {
            usleep(200_000);

            $waiting = (int) DB::scalar("select count(*) from information_schema.innodb_trx where trx_state = 'LOCK WAIT'");
        } while ($waiting < $expected && microtime(true) < $deadline);

        $this->assertSame($expected, $waiting, 'The workers did not all reach the lock.');
    }
}
