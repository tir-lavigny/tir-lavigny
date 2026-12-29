<?php

namespace Tests\Unit\Http\Controllers\BackOffice\Register;

use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\SeasonCashLedger;
use App\Http\Controllers\BackOffice\Register\OperatingDayController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Response;
use Tests\TestCase;

class OperatingDayControllerTest extends TestCase
{
    use RefreshDatabase;

    private OperatingDayController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = new OperatingDayController;
    }

    public function test_index_returns_inertia_response(): void
    {
        $season = Season::factory()->create();
        OperatingDay::factory()->count(3)->create(['season_id' => $season->id]);

        $response = $this->controller->index(Request::create('/'));

        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_index_with_season_filter_returns_inertia_response(): void
    {
        $season1 = Season::factory()->create();
        $season2 = Season::factory()->create();
        OperatingDay::factory()->create(['season_id' => $season1->id]);
        OperatingDay::factory()->create(['season_id' => $season2->id]);

        $request = Request::create('/', 'GET', ['season_id' => $season1->id]);
        $response = $this->controller->index($request);

        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_show_returns_inertia_response(): void
    {
        $season = Season::factory()->create();
        $day = OperatingDay::factory()->create(['season_id' => $season->id]);

        $response = $this->controller->show($day, app(SeasonCashLedger::class));

        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_show_with_tickets_returns_inertia_response(): void
    {
        $season = Season::factory()->create();
        $day = OperatingDay::factory()->create(['season_id' => $season->id]);
        Ticket::factory()->cash()->create(['operating_day_id' => $day->id]);

        $response = $this->controller->show($day, app(SeasonCashLedger::class));

        $this->assertInstanceOf(Response::class, $response);
    }

    public function test_operating_day_model_can_be_updated(): void
    {
        $season = Season::factory()->create();
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'cash_remark' => null,
        ]);

        $day->update(['cash_remark' => 'Short 5 CHF']);

        $this->assertDatabaseHas('operating_days', [
            'id' => $day->id,
            'cash_remark' => 'Short 5 CHF',
        ]);
    }

    public function test_operating_day_model_update_closing_balance(): void
    {
        $season = Season::factory()->create();
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closing_balance' => null,
        ]);

        $day->update(['closing_balance' => 250.00]);

        $this->assertDatabaseHas('operating_days', [
            'id' => $day->id,
            'closing_balance_cents' => 25000,
        ]);
    }

    private function openingBalanceFor(OperatingDay $day): mixed
    {
        $response = $this->controller->show($day, app(SeasonCashLedger::class));
        $request = Request::create('/', 'GET', [], [], [], ['HTTP_X_INERTIA' => 'true']);
        $content = $response->toResponse($request)->getContent();

        return json_decode((string) $content, true)['props']['openingBalance'];
    }

    public function test_opening_balance_of_a_fresh_open_day_is_the_season_initial_balance(): void
    {
        $season = Season::factory()->create(['initial_balance' => 100.00]);
        $day = OperatingDay::factory()->create(['season_id' => $season->id]);

        $this->assertEquals(100.00, $this->openingBalanceFor($day));
    }

    public function test_opening_balance_of_an_open_day_ignores_the_days_own_sales(): void
    {
        $season = Season::factory()->create(['initial_balance' => 100.00]);
        $day = OperatingDay::factory()->create(['season_id' => $season->id]);
        Ticket::factory()->cash()->create(['operating_day_id' => $day->id, 'total' => 25.00]);
        $day->recalculateTotals();

        $this->assertEquals(100.00, $this->openingBalanceFor($day->fresh()));
    }

    public function test_opening_balance_of_a_closed_day_uses_the_stored_closing_balance(): void
    {
        $season = Season::factory()->create(['initial_balance' => 100.00]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => now(),
            'closing_balance' => 150.00,
        ]);
        Ticket::factory()->cash()->create(['operating_day_id' => $day->id, 'total' => 50.00]);
        $day->recalculateTotals();

        $this->assertEquals(100.00, $this->openingBalanceFor($day->fresh()));
    }
}
