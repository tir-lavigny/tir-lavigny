<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Laravel\Nightwatch\Console\Sample;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('telescope:prune')->weekly();
Schedule::command('idempotency:prune')->daily();
Schedule::command('activitylogs:prune')->daily();

Schedule::command('invoicing:retry-documents')->hourly()->withoutOverlapping();

Schedule::command('queue:work', [
    '--stop-when-empty',
    '--max-time=50',
    '--tries=3',
    '--backoff=60',
])
    ->everyMinute()
    ->withoutOverlapping(2)
    // Runs 43,200 times a month: sampling it would eat the Nightwatch quota. Its jobs are still reported.
    ->tap(Sample::never());
