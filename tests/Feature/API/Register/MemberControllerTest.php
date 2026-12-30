<?php

namespace Tests\Feature\API\Register;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\TicketItem;
use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\API\AuthTestHelper;
use Tests\TestCase;

class MemberControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->travelTo(Carbon::parse('2026-06-15 14:00:00', 'Europe/Zurich'));
    }

    // --- seasonVouchers() ---

    public function test_season_vouchers_lists_used_and_available_vouchers_without_an_open_day(): void
    {
        $season = $this->currentSeason();
        $member = Member::factory()->create();
        $product = Product::factory()->create(['name' => 'Bière']);
        $attributes = ['season_id' => $season->id, 'member_id' => $member->id, 'product_id' => $product->id];
        $available = Voucher::factory()->create([...$attributes, 'discount_percent' => 50]);
        $used = Voucher::factory()->create([...$attributes, 'discount_percent' => null, 'discount_fixed_cents' => 120]);
        $ticket = $this->ticketOf($season, ['sold_at' => '2026-06-14 11:10:00']);
        TicketItem::factory()->create(['ticket_id' => $ticket->id, 'voucher_id' => $used->id]);

        $this->getSeasonVouchers($member)
            ->assertOk()
            ->assertExactJson(['data' => [
                [
                    'id' => $available->id,
                    'discount_percent' => '50.00',
                    'discount_fixed' => null,
                    'product_id' => $product->id,
                    'product_name' => 'Bière',
                    'ticket_id' => null,
                    'used_at' => null,
                ],
                [
                    'id' => $used->id,
                    'discount_percent' => null,
                    'discount_fixed' => '1.20',
                    'product_id' => $product->id,
                    'product_name' => 'Bière',
                    'ticket_id' => $ticket->id,
                    'used_at' => '2026-06-14T11:10:00.000000Z',
                ],
            ]]);
    }

    public function test_season_vouchers_shows_the_voucher_of_a_refunded_ticket_as_available(): void
    {
        $season = $this->currentSeason();
        $voucher = Voucher::factory()->create(['season_id' => $season->id]);
        $ticket = $this->ticketOf($season);
        TicketItem::factory()->create(['ticket_id' => $ticket->id, 'voucher_id' => $voucher->id]);
        $ticket->delete();

        $this->getSeasonVouchers($voucher->member)
            ->assertOk()
            ->assertJsonPath('data.0.id', $voucher->id)
            ->assertJsonPath('data.0.ticket_id', null);
    }

    public function test_season_vouchers_excludes_other_seasons_other_members_and_deleted_vouchers(): void
    {
        $season = $this->currentSeason();
        $lastSeason = Season::factory()->create(['start_date' => '2025-01-01', 'end_date' => '2025-12-31']);
        $member = Member::factory()->create();
        Voucher::factory()->create(['season_id' => $lastSeason->id, 'member_id' => $member->id]);
        Voucher::factory()->create(['season_id' => $season->id]);
        Voucher::factory()->create(['season_id' => $season->id, 'member_id' => $member->id])->delete();

        $this->getSeasonVouchers($member)->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_season_vouchers_returns_404_without_a_current_season(): void
    {
        $this->getSeasonVouchers(Member::factory()->create())
            ->assertNotFound()
            ->assertJsonPath('message', 'No current season.');
    }

    public function test_season_vouchers_returns_404_for_a_passive_member(): void
    {
        $this->currentSeason();

        $this->getSeasonVouchers(Member::factory()->passive()->create())
            ->assertNotFound()
            ->assertJsonPath('message', 'Member is not active.');
    }

    public function test_season_vouchers_requires_authentication(): void
    {
        $this->getJson(route('api.register.members.season-vouchers', Member::factory()->create()))->assertUnauthorized();
    }

    public function test_season_vouchers_requires_access_to_the_register(): void
    {
        $user = User::factory()->create();
        $user->assignRole('member manager');

        $this->getSeasonVouchers(Member::factory()->create(), $user)->assertForbidden();
    }

    /** @param array<string, mixed> $attributes */
    private function ticketOf(Season $season, array $attributes = []): Ticket
    {
        $day = OperatingDay::factory()->create(['season_id' => $season->id]);

        return Ticket::factory()->create(['operating_day_id' => $day->id, ...$attributes]);
    }

    private function currentSeason(): Season
    {
        return Season::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
    }

    /** @return TestResponse<Response> */
    private function getSeasonVouchers(Member $member, ?User $user = null): TestResponse
    {
        $tokens = AuthTestHelper::generateTokens($user ?? AuthTestHelper::mockUser());

        return $this->getJson(route('api.register.members.season-vouchers', $member), [
            'Authorization' => 'Bearer '.$tokens['accessToken'],
        ]);
    }
}
