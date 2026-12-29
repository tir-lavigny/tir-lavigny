<?php

namespace Tests\Feature\RegisterStock;

use App\Actions\Member\DeleteUnusedMemberVouchersAction;
use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Tickets\CreateTicket;
use App\Domains\Register\Actions\Tickets\RefundTicket;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\Voucher;
use App\Domains\Register\Services\TicketCalculator;
use App\Domains\Stock\Actions\CompactStockHistory;
use App\Domains\Stock\Actions\CompleteStockCount;
use App\Domains\Stock\Actions\CreateStockCount;
use App\Domains\Stock\Enums\StockCountType;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use App\Domains\Stock\Services\StockReport;
use App\Http\Controllers\BackOffice\Register\ReportExportController;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Confirmed bugs of Register and Stock, numbered as in the refactoring plan. Moving code must not
 * change them by accident. The commit that fixes a bug replaces assertKnownBug() with an assertion of the correct value.
 */
class KnownBugsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Season $season;

    private OperatingDay $day;

    private StockLocation $location;

    private Product $beer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-06-15 12:00:00', 'Europe/Zurich'));
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->season = Season::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'initial_balance_cents' => 0]);
        $this->day = OperatingDay::factory()->create(['season_id' => $this->season->id, 'date' => '2026-06-15', 'started_at' => now(), 'closed_at' => null]);
        $this->location = StockLocation::factory()->create(['active' => true]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $this->beer = Product::factory()->create(['is_stockable' => true, 'unit_price_cents' => 500, 'allows_custom_price' => false, 'category_id' => $category->id]);
        app(StockLedger::class)->record($this->beer, $this->location, 20, StockMovementType::Initial);
    }

    public function test_b02_open_day_is_sent_to_the_pos_without_its_ticket_lines(): void
    {
        $this->sell();

        $ticket = $this->pos('GET', route('api.register.operating-days.current'))->assertOk()->json('data.tickets.0');

        $this->assertKnownBug(correct: true, today: false, actual: array_key_exists('ticketItems', $ticket));
    }

    public function test_b03_past_day_cannot_be_opened_when_today_has_one(): void
    {
        $this->day->update(['closed_at' => now()]);

        $this->office('POST', route('bo.register.operating-days.store'), ['season_id' => $this->season->id, 'date' => '2026-06-01']);

        $this->assertKnownBug(correct: true, today: false, actual: OperatingDay::whereDate('date', '2026-06-01')->exists());
    }

    public function test_b04_opening_an_existing_past_day_is_a_server_error(): void
    {
        $this->day->update(['closed_at' => now(), 'date' => '2026-06-01']);

        $response = $this->office('POST', route('bo.register.operating-days.store'), ['season_id' => $this->season->id, 'date' => '2026-06-01']);

        $this->assertKnownBug(correct: 302, today: 500, actual: $response->getStatusCode());
    }

    #[TestWith(['api.register.tickets.store', ['operating_day_id' => null]], 'ticket without day')]
    #[TestWith(['api.register.tickets.store', ['items' => 'x']], 'ticket with invalid items')]
    #[TestWith(['api.register.tickets.preview', ['operating_day_id' => null]], 'preview without day')]
    public function test_b05_incomplete_ticket_is_a_server_error(string $route, array $invalid): void
    {
        $response = $this->pos('POST', route($route), $invalid + [
            'payment_method' => 'cash', 'operating_day_id' => $this->day->id, 'sold_at' => now()->toIso8601String(),
            'stock_location_id' => $this->location->id, 'items' => [['product_id' => $this->beer->id, 'quantity' => 1]],
        ]);

        $this->assertKnownBug(correct: 422, today: 500, actual: $response->getStatusCode());
    }

    public function test_b06_custom_price_is_accepted_on_a_fixed_price_product(): void
    {
        $response = $this->pos('POST', route('api.register.tickets.store'), [
            'payment_method' => 'cash', 'operating_day_id' => $this->day->id, 'sold_at' => now()->toIso8601String(), 'stock_location_id' => $this->location->id,
            'items' => [['product_id' => $this->beer->id, 'quantity' => 1, 'custom_unit_price' => -50]],
        ]);

        $this->assertKnownBug(correct: 422, today: 201, actual: $response->getStatusCode());
    }

    #[TestWith([null, 800, '5,00', '8,00'], 'fixed discount above the price')]
    #[TestWith([0, 200, '2,00', ''], 'fixed discount saved with 0 %')]
    public function test_b07_report_shows_another_discount_than_the_one_applied(?int $percent, int $fixedCents, string $correct, string $today): void
    {
        $voucher = $this->createVoucher(['discount_percent' => $percent, 'discount_fixed_cents' => $fixedCents]);
        $this->sell(1, ['voucher_ids' => [$voucher->id]]);

        $rows = iterator_to_array(app(ReportExportController::class)->getRows($this->season, 'items'), false);

        $this->assertKnownBug($correct, $today, $rows[0]['Réduction']);
    }

    public function test_b08_attaching_the_same_child_twice_is_a_server_error(): void
    {
        $body = ['child_product_id' => Product::factory()->create()->id, 'quantity' => 1];
        $this->office('POST', route('bo.register.products.attach-child', $this->beer), $body);

        $response = $this->office('POST', route('bo.register.products.attach-child', $this->beer), $body);

        $this->assertKnownBug(correct: 302, today: 500, actual: $response->getStatusCode());
    }

    public function test_b08b_product_can_be_its_own_child(): void
    {
        $this->office('POST', route('bo.register.products.attach-child', $this->beer), ['child_product_id' => $this->beer->id, 'quantity' => 1]);

        $this->assertKnownBug(correct: 0, today: 1, actual: $this->beer->childProducts()->count());
    }

    public function test_b10_refund_after_a_compaction_does_not_restore_the_stock(): void
    {
        $ticket = $this->sell();
        $this->compact();
        $this->travel(1)->minutes();

        app(RefundTicket::class)->execute($ticket);

        $this->assertKnownBug(correct: 20, today: 18, actual: $this->stockOnHand());
    }

    public function test_b11_season_report_loses_the_movements_archived_by_a_compaction(): void
    {
        $this->sell();
        $this->compact();
        $report = app(StockReport::class);

        $stock = iterator_to_array($report->levelRows($this->season->start_date, $this->season->end_date), false);
        $movements = iterator_to_array($report->movementRows($this->season->start_date, $this->season->end_date), false);

        $this->assertKnownBug(correct: [2, 18, 2], today: [0, 0, 0], actual: [$stock[0]['Ventes'], $stock[0]['Variation saison'], count($movements)]);
    }

    public function test_b12_completed_count_can_be_rewritten(): void
    {
        $count = $this->startCount();
        $complete = fn (int $quantity): TestResponse => $this->office('POST', route('bo.stock.counts.complete', $count), [
            'lines' => [['product_id' => $this->beer->id, 'counted_quantity' => $quantity]],
        ]);
        $complete(18);

        $status = $complete(99)->getStatusCode();

        $this->assertKnownBug(correct: [18, 302], today: [99, 500], actual: [$count->stockCountLines()->firstOrFail()->counted_quantity, $status]);
    }

    public function test_b13_sale_during_a_count_is_deducted_twice(): void
    {
        $count = $this->startCount();
        $this->sell();
        $count->stockCountLines()->update(['counted_quantity' => 18]);

        app(CompleteStockCount::class)->execute($count);

        $this->assertKnownBug(correct: 18, today: 16, actual: $this->stockOnHand());
    }

    public function test_b14_ticket_of_a_deleted_product_cannot_be_refunded(): void
    {
        $ticket = $this->sell();
        $this->beer->delete();

        $response = $this->pos('POST', route('api.register.tickets.refund', $ticket));

        $this->assertKnownBug(correct: [200, true], today: [500, false], actual: [$response->getStatusCode(), Ticket::withTrashed()->findOrFail($ticket->id)->trashed()]);
    }

    public function test_b15_movements_export_fails_with_a_deleted_product(): void
    {
        $this->sell();
        $this->beer->delete();

        try {
            $result = count(iterator_to_array(app(StockReport::class)->movementRows($this->season->start_date, $this->season->end_date), false));
        } catch (\ErrorException $exception) {
            $result = $exception->getMessage();
        }

        $this->assertKnownBug(correct: 2, today: 'Attempt to read property "name" on null', actual: $result);
    }

    public function test_b16_count_cannot_be_completed_when_a_product_was_deleted_meanwhile(): void
    {
        $count = $this->startCount();
        $this->beer->delete();

        $response = $this->office('POST', route('bo.stock.counts.complete', $count), ['lines' => [['product_id' => $this->beer->id, 'counted_quantity' => 3]]]);

        $this->assertKnownBug(correct: [302, 'completed'], today: [500, 'pending'], actual: [$response->getStatusCode(), $count->refresh()->status]);
    }

    public function test_b17_sale_in_the_same_second_as_a_compaction_is_lost(): void
    {
        $this->compact();
        $this->sell();

        $this->assertKnownBug(correct: 18, today: 20, actual: $this->stockOnHand());
    }

    public function test_b18_stock_is_wrong_when_a_product_was_not_stockable_during_a_compaction(): void
    {
        $this->compact();
        $this->travel(1)->minutes();
        $this->sell(5);
        $this->beer->update(['is_stockable' => false]);
        $this->travel(1)->minutes();
        $this->compact();
        $this->beer->update(['is_stockable' => true]);

        $inList = app(StockLevels::class)->forLocation($this->location)->firstWhere('product_id', $this->beer->id)['quantity'];

        $this->assertKnownBug(correct: [15, 15], today: [20, 0], actual: [$this->stockOnHand(), $inList]);
    }

    #[TestWith(['location'], 'inactive location')]
    #[TestWith(['product'], 'product without stock')]
    public function test_b19_refused_loss_is_a_server_error(string $refused): void
    {
        $refused === 'location' ? $this->location->update(['active' => false]) : $this->beer->update(['is_stockable' => false]);

        $response = $this->recordLoss();

        $this->assertKnownBug(correct: 422, today: 500, actual: $response->getStatusCode());
    }

    public function test_b19c_transfer_to_the_same_location_is_a_server_error(): void
    {
        $response = $this->office('POST', route('bo.stock.transfers.store', $this->location), [
            'to_location_id' => $this->location->id, 'items' => [['product_id' => $this->beer->id, 'quantity' => 1]],
        ]);

        $this->assertKnownBug(correct: 302, today: 500, actual: $response->getStatusCode());
    }

    public function test_b20_loss_just_after_midnight_is_missing_from_the_day(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 00:30:00', 'Europe/Zurich'));
        $this->recordLoss()->assertCreated();

        $losses = $this->pos('GET', route('api.stock.losses.index', [$this->location, $this->day]))->json('data');

        $this->assertKnownBug(correct: 1, today: 0, actual: count($losses));
    }

    public function test_b21_refunded_voucher_is_shown_as_unused_but_not_deleted_as_such(): void
    {
        $voucher = $this->createVoucher(['discount_percent' => 100]);
        app(RefundTicket::class)->execute($this->sell(1, ['voucher_ids' => [$voucher->id]]));
        $this->assertFalse($voucher->refresh()->isUsed());

        $deleted = app(DeleteUnusedMemberVouchersAction::class)->execute($voucher->member);

        $this->assertKnownBug(correct: 1, today: 0, actual: $deleted);
    }

    private function assertKnownBug(mixed $correct, mixed $today, mixed $actual): void
    {
        $this->assertNotSame($correct, $actual, 'This known bug is fixed: assert the correct value instead.');
        $this->assertSame($today, $actual, 'This known bug changed without being fixed.');
    }

    /** @param array<string, mixed> $item */
    private function sell(int $quantity = 2, array $item = []): Ticket
    {
        return app(CreateTicket::class)->execute([
            'payment_method' => 'cash', 'sold_at' => now()->toDateTimeString(), 'stock_location_id' => $this->location->id,
            'items' => [['product_id' => $this->beer->id, 'quantity' => $quantity] + $item],
        ], $this->day, app(TicketCalculator::class));
    }

    private function recordLoss(): TestResponse
    {
        return $this->pos('POST', route('api.stock.losses.store'), [
            'operating_day_id' => $this->day->id, 'stock_location_id' => $this->location->id,
            'product_id' => $this->beer->id, 'quantity' => 1, 'reason' => 'Cassé',
        ]);
    }

    private function startCount(): StockCount
    {
        return app(CreateStockCount::class)->execute($this->season->id, $this->location, StockCountType::Adjustment, collect([$this->beer]));
    }

    private function compact(): void
    {
        app(CompactStockHistory::class)->execute($this->location);
    }

    private function stockOnHand(): int
    {
        return app(StockLevels::class)->forProduct($this->beer, $this->location);
    }

    /** @param array<string, mixed> $attributes */
    private function createVoucher(array $attributes): Voucher
    {
        return Voucher::factory()->create($attributes + [
            'product_id' => $this->beer->id, 'season_id' => $this->season->id, 'member_id' => Member::factory()->create()->id,
        ]);
    }

    /** @param array<string, mixed> $body */
    private function pos(string $method, string $url, array $body = []): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')->json($method, $url, $body, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    /** @param array<string, mixed> $body */
    private function office(string $method, string $url, array $body): TestResponse
    {
        return $this->actingAs($this->admin, 'web')->call($method, $url, $body);
    }
}
