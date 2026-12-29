<?php

namespace Tests\Feature;

use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function backOfficeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('editor');

        return $user;
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get('back-office/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = $this->backOfficeUser();
        $this->actingAs($user);

        $response = $this->get('back-office/dashboard');
        $response->assertStatus(200);
    }

    public function test_daily_sales_is_empty_when_no_current_season()
    {
        $user = $this->backOfficeUser();
        $this->actingAs($user);

        Season::factory()->create([
            'start_date' => now()->subYear(),
            'end_date' => now()->subMonth(),
        ]);

        $this->get('back-office/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Dashboard')
                ->where('dailySales', [])
            );
    }

    public function test_daily_sales_returns_cash_and_twint_totals_per_day()
    {
        $user = $this->backOfficeUser();
        $this->actingAs($user);

        $season = Season::factory()->create([
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(),
        ]);

        OperatingDay::factory()->create([
            'season_id' => $season->id,
            'date' => now()->startOfMonth(),
            'total_cash' => 130,
            'total_twint' => 70,
        ]);

        OperatingDay::factory()->create([
            'season_id' => $season->id,
            'date' => now()->addDay(),
            'total_cash' => 200,
            'total_twint' => 80,
        ]);

        $this->get('back-office/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Dashboard')
                ->where('dailySales', fn ($sales) => $sales->count() === 2
                    && $sales[0]['cash'] === '130.00'
                    && $sales[0]['twint'] === '70.00'
                    && $sales[1]['cash'] === '200.00'
                    && $sales[1]['twint'] === '80.00'
                )
            );
    }

    public function test_daily_sales_are_shown_on_the_last_day_of_the_season()
    {
        $this->travelTo(Carbon::parse('2026-12-31 14:00:00', 'Europe/Zurich'));
        $this->actingAs($this->backOfficeUser());
        $season = Season::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        OperatingDay::factory()->create(['season_id' => $season->id, 'date' => '2026-12-31']);

        $this->get('back-office/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Dashboard')
                ->has('dailySales', 1)
            );
    }

    public function test_daily_sales_ignores_operating_days_from_other_seasons()
    {
        $user = $this->backOfficeUser();
        $this->actingAs($user);

        $currentSeason = Season::factory()->create([
            'start_date' => now()->startOfMonth(),
            'end_date' => now()->endOfMonth(),
        ]);

        $otherSeason = Season::factory()->create([
            'start_date' => now()->subYear()->startOfMonth(),
            'end_date' => now()->subYear()->endOfMonth(),
        ]);

        OperatingDay::factory()->create([
            'season_id' => $currentSeason->id,
            'date' => now()->startOfMonth(),
            'total_cash' => 100,
            'total_twint' => 50,
        ]);

        OperatingDay::factory()->create([
            'season_id' => $otherSeason->id,
            'date' => now()->subYear()->startOfMonth(),
            'total_cash' => 999,
            'total_twint' => 999,
        ]);

        $this->get('back-office/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Dashboard')
                ->where('dailySales', fn ($sales) => $sales->count() === 1
                    && $sales[0]['cash'] === '100.00'
                    && $sales[0]['twint'] === '50.00'
                )
            );
    }
}
