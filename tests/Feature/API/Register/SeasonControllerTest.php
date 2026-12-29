<?php

namespace Tests\Feature\API\Register;

use App\Domains\Register\Models\Season;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\API\AuthTestHelper;
use Tests\TestCase;

class SeasonControllerTest extends TestCase
{
    use RefreshDatabase;

    private function getCurrentSeason(): TestResponse
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $tokens = AuthTestHelper::generateTokens(AuthTestHelper::mockUser());

        return $this->getJson(route('api.register.seasons.current'), [
            'Authorization' => 'Bearer '.$tokens['accessToken'],
        ]);
    }

    /** @return array<string, array{string}> */
    public static function momentsDuringSeason(): array
    {
        return [
            'first minute of the first day' => ['2026-01-01 00:00:00'],
            'middle of the season' => ['2026-06-15 14:00:00'],
            'start of the last day' => ['2026-12-31 00:00:00'],
            'afternoon of the last day' => ['2026-12-31 14:00:00'],
            'last minute of the last day' => ['2026-12-31 23:59:59'],
        ];
    }

    #[DataProvider('momentsDuringSeason')]
    public function test_current_returns_the_season_from_its_first_to_its_last_day(string $swissTime): void
    {
        $this->travelTo(Carbon::parse($swissTime, 'Europe/Zurich'));
        $season = Season::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']);

        $this->getCurrentSeason()
            ->assertOk()
            ->assertJsonPath('data.id', $season->id);
    }

    /** @return array<string, array{string}> */
    public static function momentsOutsideSeason(): array
    {
        return [
            'just before the first day' => ['2025-12-31 23:59:59'],
            'just after the last day' => ['2027-01-01 00:00:00'],
        ];
    }

    #[DataProvider('momentsOutsideSeason')]
    public function test_current_returns_404_outside_the_season(string $swissTime): void
    {
        $this->travelTo(Carbon::parse($swissTime, 'Europe/Zurich'));
        Season::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']);

        $this->getCurrentSeason()
            ->assertNotFound()
            ->assertExactJson(['data' => null]);
    }

    public function test_current_returns_the_new_season_on_a_day_shared_by_two_seasons(): void
    {
        $this->travelTo(Carbon::parse('2026-07-01 14:00:00', 'Europe/Zurich'));
        Season::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-07-01']);
        $newSeason = Season::factory()->create(['start_date' => '2026-07-01', 'end_date' => '2026-12-31']);

        $this->getCurrentSeason()
            ->assertOk()
            ->assertJsonPath('data.id', $newSeason->id);
    }
}
