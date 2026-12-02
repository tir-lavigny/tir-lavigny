<?php

namespace Tests;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Sleep;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        $this->withoutVite();
    }

    protected function toUtc(?string $localDatetime): ?string
    {
        if (! $localDatetime) {
            return null;
        }

        return Carbon::parse($localDatetime, 'Europe/Zurich')->utc()->toDateTimeString();
    }
}
