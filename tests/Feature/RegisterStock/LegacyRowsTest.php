<?php

namespace Tests\Feature\RegisterStock;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\PriceList;
use App\Domains\Catalog\Models\Product;
use App\Domains\Invoicing\Models\Payment;
use App\Domains\Register\Actions\Tickets\RefundTicket;
use App\Domains\Register\Models\CashMovement;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\Voucher;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockSnapshot;
use App\Domains\Stock\Models\StockTransfer;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use App\Domains\Stock\Services\StockReport;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Production rows hold these class names as plain text. They must stay readable, and stay the stored names, wherever
 * the classes move.
 */
class LegacyRowsTest extends TestCase
{
    use RefreshDatabase;

    private Season $season;

    private StockLocation $location;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->season = Season::factory()->create(['start_date' => now()->startOfYear(), 'end_date' => now()->endOfYear()]);
        $this->location = StockLocation::factory()->create(['active' => true]);
        $this->product = Product::factory()->create(['is_stockable' => true]);
    }

    public function test_refund_of_a_ticket_sold_before_the_deployment_restores_the_stock(): void
    {
        $ticket = $this->createTicket();
        $this->insertStoredMovement('App\Models\Ticket', $ticket->id);

        app(RefundTicket::class)->execute($ticket);

        $this->assertSame(0, app(StockLevels::class)->forProduct($this->product, $this->location));
    }

    #[TestWith(['App\Models\Ticket', 'Ticket #7'])]
    #[TestWith(['App\Models\StockCount', ''])]
    #[TestWith(['App\Models\StockTransfer', ''])]
    public function test_stock_export_still_names_the_ticket_of_an_old_movement(string $storedName, string $label): void
    {
        $this->insertStoredMovement($storedName, 7);

        $rows = iterator_to_array(app(StockReport::class)->movementRows($this->season->start_date, $this->season->end_date), false);

        $this->assertSame($label, $rows[0]['Référence']);
    }

    #[TestWith(['App\Models\Ticket'])]
    #[TestWith(['App\Models\StockCount'])]
    #[TestWith(['App\Models\StockTransfer'])]
    public function test_movements_keep_their_stored_names(string $storedName): void
    {
        $origin = $this->createOrigin($storedName);

        $movement = app(StockLedger::class)->record($this->product, $this->location, -1, StockMovementType::Sale, $origin);

        $this->assertSame($storedName, DB::table('stock_movements')->where('id', $movement->id)->value('reference_type'));
        $this->assertTrue($origin->is(StockMovement::findOrFail($movement->id)->reference));
    }

    /** @param class-string<Model> $model */
    #[TestWith([CashMovement::class, 'App\Models\CashMovement'])]
    #[TestWith([Category::class, 'App\Models\Category'])]
    #[TestWith([OperatingDay::class, 'App\Models\OperatingDay'])]
    #[TestWith([PriceList::class, 'App\Models\PriceList'])]
    #[TestWith([Product::class, 'App\Models\Product'])]
    #[TestWith([Season::class, 'App\Models\Season'])]
    #[TestWith([StockCount::class, 'App\Models\StockCount'])]
    #[TestWith([StockLocation::class, 'App\Models\StockLocation'])]
    #[TestWith([StockMovement::class, 'App\Models\StockMovement'])]
    #[TestWith([StockSnapshot::class, 'App\Models\StockSnapshot'])]
    #[TestWith([StockTransfer::class, 'App\Models\StockTransfer'])]
    #[TestWith([Ticket::class, 'App\Models\Ticket'])]
    #[TestWith([Voucher::class, 'App\Models\Voucher'])]
    #[TestWith([Payment::class, 'App\Domains\Invoicing\Models\Payment'])]
    public function test_activity_log_keeps_its_stored_names(string $model, string $storedName): void
    {
        $id = $model::factory()->create()->getKey();

        $this->assertDatabaseHas('activity_logs', ['model' => $storedName, 'model_id' => $id, 'action' => 'created']);
    }

    public function test_dashboard_hides_old_and_new_activity_of_stock_movements(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);
        DB::table('activity_logs')->delete();
        DB::table('activity_logs')->insert(array_map(fn (string $model): array => [
            'model' => $model, 'model_id' => 1, 'action' => 'created', 'changes' => '{}',
            'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ], ['App\Models\StockMovement', 'App\Models\Season']));
        app(StockLedger::class)->record($this->product, $this->location, 1, StockMovementType::Purchase);

        $page = $this->get(route('dashboard'))->assertOk()->viewData('page');

        $this->assertSame(['App\Models\Season'], collect($page['props']['activities'])->pluck('model')->all());
    }

    private function createTicket(): Ticket
    {
        $day = OperatingDay::factory()->create(['season_id' => $this->season->id, 'date' => today()]);

        return Ticket::factory()->cash()->create(['operating_day_id' => $day->id, 'stock_location_id' => $this->location->id]);
    }

    private function createOrigin(string $storedName): Model
    {
        return match ($storedName) {
            'App\Models\Ticket' => $this->createTicket(),
            'App\Models\StockCount' => StockCount::factory()->create(),
            default => StockTransfer::factory()->create(),
        };
    }

    private function insertStoredMovement(string $referenceType, int $referenceId): void
    {
        DB::table('stock_movements')->insert([
            'stock_location_id' => $this->location->id, 'product_id' => $this->product->id, 'season_id' => $this->season->id,
            'quantity' => -2, 'type' => 'sale', 'reference_type' => $referenceType, 'reference_id' => $referenceId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
