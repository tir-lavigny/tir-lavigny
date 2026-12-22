<?php

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Laravel\Nightwatch\Facades\Nightwatch;
use Tests\TestCase;

class ScheduleNightwatchSamplingTest extends TestCase
{
    public function test_the_every_minute_queue_worker_is_not_reported_to_nightwatch(): void
    {
        $this->assertFalse($this->isReported('queue:work'));
    }

    public function test_other_scheduled_tasks_are_still_reported_to_nightwatch(): void
    {
        $this->assertTrue($this->isReported('invoicing:retry-documents'));
    }

    private function isReported(string $command): bool
    {
        $task = collect(app(Schedule::class)->events())
            ->sole(fn (Event $event): bool => str_contains((string) $event->command, $command));

        Nightwatch::configureScheduledTaskSampling($task);

        return Nightwatch::sampling();
    }
}
