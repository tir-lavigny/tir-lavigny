<?php

namespace Tests\Unit\Http\Controllers\BackOffice\Register;

use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Http\Controllers\BackOffice\Register\ReportController;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Response;
use Tests\TestCase;

class ReportControllerTest extends TestCase
{
    use RefreshDatabase;

    private ReportController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = new ReportController;
    }

    public function test_day_detail_returns_inertia_response(): void
    {
        $season = Season::factory()->create();
        $day = OperatingDay::factory()->create(['season_id' => $season->id]);

        $response = $this->controller->dayDetail($day);

        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_day_summary_returns_inertia_response(): void
    {
        $season = Season::factory()->create();
        $day = OperatingDay::factory()->create(['season_id' => $season->id]);

        $response = $this->controller->daySummary($day);

        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_period_returns_inertia_response(): void
    {
        $request = Request::create('/reports/period', 'GET', [
            'from' => Carbon::now()->subWeek()->toDateString(),
            'to' => Carbon::now()->toDateString(),
            'detail' => 'balance',
        ]);

        $response = $this->controller->period($request);

        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_season_returns_inertia_response(): void
    {
        $season = Season::factory()->create();
        $request = Request::create("/register/reports/season/{$season->id}", 'GET');

        $response = $this->controller->season($request, $season);

        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_season_with_operating_days_returns_inertia_response(): void
    {
        $season = Season::factory()->create();
        OperatingDay::factory()->create(['season_id' => $season->id]);
        OperatingDay::factory()->create(['season_id' => $season->id]);
        $request = Request::create("/register/reports/season/{$season->id}", 'GET');

        $response = $this->controller->season($request, $season);

        $this->assertInstanceOf(Response::class, $response);
    }
}
