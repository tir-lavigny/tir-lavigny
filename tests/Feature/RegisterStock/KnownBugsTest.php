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
 * Bugs of Register and Stock found and fixed during the refactoring, numbered as in its plan.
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

    public function test_b02_open_day_is_sent_to_the_pos_with_its_ticket_lines(): void
    {
        $this->sell();

        $ticket = $this->pos('GET', route('api.register.operating-days.current'))->assertOk()->json('data.tickets.0');

        $this->assertSame([2], array_column($ticket['ticketItems'], 'quantity'));
    }

    public function test_b03_past_day_can_be_opened_when_today_has_one(): void
    {
        $this->day->update(['closed_at' => now()]);

        $this->office('POST', route('bo.register.operating-days.store'), ['season_id' => $this->season->id, 'date' => '2026-06-01']);

        $this->assertTrue(OperatingDay::whereDate('date', '2026-06-01')->exists());
    }

    public function test_b04_opening_an_existing_past_day_shows_a_message(): void
    {
        $this->day->update(['closed_at' => now(), 'date' => '2026-06-01']);

        $response = $this->office('POST', route('bo.register.operating-days.store'), ['season_id' => $this->season->id, 'date' => '2026-06-01']);

        $response->assertRedirect()->assertSessionHasErrors(['date']);
    }

    #[TestWith(['api.register.tickets.store', ['operating_day_id' => null], 422], 'ticket without day')]
    #[TestWith(['api.register.tickets.store', ['items' => 'x'], 422], 'ticket with invalid items')]
    #[TestWith(['api.register.tickets.preview', ['operating_day_id' => null], 404], 'preview without day')]
    public function test_b05_incomplete_ticket_is_refused(string $route, array $invalid, int $status): void
    {
        $response = $this->pos('POST', route($route), $invalid + [
            'payment_method' => 'cash', 'operating_day_id' => $this->day->id, 'sold_at' => now()->toIso8601String(),
            'stock_location_id' => $this->location->id, 'items' => [['product_id' => $this->beer->id, 'quantity' => 1]],
        ]);

        $response->assertStatus($status);
    }

    public function test_b06_custom_price_is_refused_on_a_fixed_price_product(): void
    {
        $response = $this->pos('POST', route('api.register.tickets.store'), [
            'payment_method' => 'cash', 'operating_day_id' => $this->day->id, 'sold_at' => now()->toIso8601String(), 'stock_location_id' => $this->location->id,
            'items' => [['product_id' => $this->beer->id, 'quantity' => 1, 'custom_unit_price' => -50]],
        ]);

        $response->assertUnprocessable()->assertJsonValidationErrors(['items.0.custom_unit_price' => 'This product has a fixed price.']);
    }

    #[TestWith([null, 800, '5,00'], 'fixed discount above the price')]
    #[TestWith([0, 200, '2,00'], 'fixed discount saved with 0 %')]
    public function test_b07_report_shows_the_discount_applied(?int $percent, int $fixedCents, string $discount): void
    {
        $voucher = $this->createVoucher(['discount_percent' => $percent, 'discount_fixed_cents' => $fixedCents]);
        $this->sell(1, ['voucher_ids' => [$voucher->id]]);

        $rows = iterator_to_array(app(ReportExportController::class)->getRows($this->season, 'items'), false);

        $this->assertSame($discount, $rows[0]['Réduction']);
    }

    public function test_b08_attaching_the_same_child_twice_shows_a_message(): void
    {
        $body = ['child_product_id' => Product::factory()->create()->id, 'quantity' => 1];
        $this->office('POST', route('bo.register.products.attach-child', $this->beer), $body);

        $response = $this->office('POST', route('bo.register.products.attach-child', $this->beer), $body);

        $response->assertRedirect()->assertSessionHasErrors(['child_product_id' => 'Ce sous-produit est déjà ajouté.']);
    }

    public function test_b08b_product_cannot_be_its_own_child(): void
    {
        $this->office('POST', route('bo.register.products.attach-child', $this->beer), ['child_product_id' => $this->beer->id, 'quantity' => 1]);

        $this->assertSame(0, $this->beer->childProducts()->count());
    }

    public function test_b10_refund_after_a_compaction_restores_the_stock(): void
    {
        $ticket = $this->sell();
        $this->compact();
        $this->travel(1)->minutes();

        app(RefundTicket::class)->execute($ticket);

        $this->assertSame(20, $this->stockOnHand());
    }

    public function test_b11_season_report_includes_the_movements_archived_by_a_compaction(): void
    {
        $this->sell();
        $this->compact();
        $report = app(StockReport::class);

        $stock = iterator_to_array($report->levelRows($this->season->start_date, $this->season->end_date), false);
        $movements = iterator_to_array($report->movementRows($this->season->start_date, $this->season->end_date), false);

        $this->assertSame([2, 18, 2], [$stock[0]['Ventes'], $stock[0]['Variation saison'], count($movements)]);
    }

    public function test_b12_completed_count_cannot_be_rewritten(): void
    {
        $count = $this->startCount();
        $complete = fn (int $quantity): TestResponse => $this->office('POST', route('bo.stock.counts.complete', $count), [
            'lines' => [['product_id' => $this->beer->id, 'counted_quantity' => $quantity]],
        ]);
        $complete(18);

        $status = $complete(99)->getStatusCode();

        $this->assertSame([18, 302], [$count->stockCountLines()->firstOrFail()->counted_quantity, $status]);
        $this->assertSame('Cet inventaire est déjà terminé.', session('error'));
    }

    public function test_b13_stock_equals_the_counted_quantity_after_a_sale_during_the_count(): void
    {
        $count = $this->startCount();
        $this->sell();

        app(CompleteStockCount::class)->execute($count, [$this->beer->id => 18]);

        $this->assertSame(18, $this->stockOnHand());
    }

    public function test_b14_ticket_of_a_deleted_product_can_be_refunded(): void
    {
        $ticket = $this->sell();
        $this->beer->delete();

        $response = $this->pos('POST', route('api.register.tickets.refund', $ticket));

        $response->assertOk();
        $this->assertSoftDeleted($ticket);
        $this->assertSame(20, $this->stockOnHand());
    }

    public function test_b15_movements_export_names_a_deleted_product(): void
    {
        $this->sell();
        $this->beer->delete();

        $rows = iterator_to_array(app(StockReport::class)->movementRows($this->season->start_date, $this->season->end_date), false);

        $this->assertSame([$this->beer->name, $this->beer->name], array_column($rows, 'Produit'));
    }

    public function test_b16_count_can_be_completed_when_a_product_was_deleted_meanwhile(): void
    {
        $count = $this->startCount();
        $this->beer->delete();

        $response = $this->office('POST', route('bo.stock.counts.complete', $count), ['lines' => [['product_id' => $this->beer->id, 'counted_quantity' => 3]]]);

        $response->assertRedirect(route('bo.stock.counts.show', $count));
        $this->assertSame(['completed', 3], [$count->refresh()->status, $this->stockOnHand()]);
    }

    public function test_b17_sale_in_the_same_second_as_a_compaction_is_counted(): void
    {
        $this->compact();
        $this->sell();

        $this->assertSame(18, $this->stockOnHand());
    }

    public function test_b18_stock_is_kept_when_a_product_was_not_stockable_during_a_compaction(): void
    {
        $this->compact();
        $this->travel(1)->minutes();
        $this->sell(5);
        $this->beer->update(['is_stockable' => false]);
        $this->travel(1)->minutes();
        $this->compact();
        $this->beer->update(['is_stockable' => true]);

        $inList = app(StockLevels::class)->forLocation($this->location)->firstWhere('product_id', $this->beer->id)['quantity'];

        $this->assertSame([15, 15], [$this->stockOnHand(), $inList]);
    }

    #[TestWith(['stock_location_id', 'Cet emplacement n\'existe pas ou est désactivé.'], 'inactive location')]
    #[TestWith(['product_id', 'Ce produit n\'existe pas ou n\'est pas suivi en stock.'], 'product without stock')]
    public function test_b19_refused_loss_shows_a_message(string $field, string $message): void
    {
        $field === 'product_id' ? $this->beer->update(['is_stockable' => false]) : $this->location->update(['active' => false]);

        $this->recordLoss()->assertUnprocessable()->assertJsonPath("errors.{$field}", [$message]);
    }

    public function test_b19c_transfer_to_the_same_location_shows_a_message(): void
    {
        $response = $this->office('POST', route('bo.stock.transfers.store', $this->location), [
            'to_location_id' => $this->location->id, 'items' => [['product_id' => $this->beer->id, 'quantity' => 1]],
        ]);

        $response->assertRedirect()->assertSessionHasErrors(['to_location_id' => 'Choisissez un autre emplacement que celui de départ.']);
    }

    public function test_b20_loss_just_after_midnight_belongs_to_the_day(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 00:30:00', 'Europe/Zurich'));
        $this->recordLoss()->assertCreated();

        $losses = $this->pos('GET', route('api.stock.losses.index', [$this->location, $this->day]))->json('data');

        $this->assertCount(1, $losses);
    }

    public function test_b21_refunded_voucher_is_deleted_as_an_unused_one(): void
    {
        $voucher = $this->createVoucher(['discount_percent' => 100]);
        app(RefundTicket::class)->execute($this->sell(1, ['voucher_ids' => [$voucher->id]]));
        $this->assertFalse($voucher->refresh()->isUsed());

        $deleted = app(DeleteUnusedMemberVouchersAction::class)->execute($voucher->member);

        $this->assertSame(1, $deleted);
    }

    public function test_b22_losses_stay_listed_after_a_compaction(): void
    {
        app(StockLedger::class)->record($this->beer, StockLocation::factory()->create(), -1, StockMovementType::Loss);
        $this->recordLoss()->assertCreated();

        app(CompactStockHistory::class)->execute($this->location);

        $dayLosses = $this->pos('GET', route('api.stock.losses.index', [$this->location, $this->day]))->json('data');
        $this->assertCount(1, $dayLosses);
        $this->assertSame($this->beer->id, $dayLosses[0]['product']['id']);

        $allLosses = $this->office('GET', route('bo.stock.losses.index'), [])->inertiaProps('losses.data');
        $this->assertCount(2, $allLosses);
        $this->assertCount(2, array_unique(array_column($allLosses, 'id')), 'The pages use the id as the key of each line.');
    }

    /** @param array<string, mixed> $item */
    private function sell(int $quantity = 2, array $item = []): Ticket
    {
        return app(CreateTicket::class)->execute($this->day, [
            'payment_method' => 'cash', 'sold_at' => now()->toDateTimeString(), 'stock_location_id' => $this->location->id,
            'items' => [['product_id' => $this->beer->id, 'quantity' => $quantity] + $item],
        ]);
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
