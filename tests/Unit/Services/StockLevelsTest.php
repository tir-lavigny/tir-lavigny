<?php

namespace Tests\Unit\Services;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockSnapshot;
use App\Domains\Stock\Models\StockSnapshotLine;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockLevelsTest extends TestCase
{
    use RefreshDatabase;

    private StockLedger $stockLedger;

    private StockLevels $stockLevels;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockLedger = new StockLedger;
        $this->stockLevels = new StockLevels;
    }

    public function test_get_stock_for_product_without_snapshot(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 50,
            type: StockMovementType::Purchase,
        );

        $this->assertEquals(50, $this->stockLevels->forProduct($product, $location));
    }

    public function test_get_stock_for_product_with_snapshot(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 100,
            type: StockMovementType::Purchase,
        );

        $snapshot = StockSnapshot::create([
            'stock_location_id' => $location->id,
            'snapshot_at' => now()->addSecond(),
        ]);
        StockSnapshotLine::create([
            'stock_snapshot_id' => $snapshot->id,
            'product_id' => $product->id,
            'quantity' => 100,
        ]);

        $this->assertEquals(100, $this->stockLevels->forProduct($product, $location));
    }

    public function test_get_stock_for_product_snapshot_plus_post_movements(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 100,
            type: StockMovementType::Purchase,
        );

        $snapshot = StockSnapshot::create([
            'stock_location_id' => $location->id,
            'snapshot_at' => now(),
        ]);
        StockSnapshotLine::create([
            'stock_snapshot_id' => $snapshot->id,
            'product_id' => $product->id,
            'quantity' => 100,
        ]);

        Carbon::setTestNow(Carbon::now()->addSecond());

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -10,
            type: StockMovementType::Sale,
        );

        $this->assertEquals(90, $this->stockLevels->forProduct($product, $location));

        Carbon::setTestNow();
    }

    public function test_get_stock_for_location_without_snapshot(): void
    {
        $location = StockLocation::factory()->create();
        $beer = Product::factory()->create(['is_stockable' => true, 'name' => 'Beer']);
        $coffee = Product::factory()->create(['is_stockable' => true, 'name' => 'Coffee']);

        $this->stockLedger->record(
            product: $beer,
            location: $location,
            quantity: 50,
            type: StockMovementType::Purchase,
        );

        $stock = $this->stockLevels->forLocation($location);

        $this->assertCount(2, $stock);
        $beerStock = $stock->firstWhere('product_id', $beer->id);
        $this->assertEquals(50, $beerStock['quantity']);
        $coffeeStock = $stock->firstWhere('product_id', $coffee->id);
        $this->assertEquals(0, $coffeeStock['quantity']);
    }

    public function test_get_stock_for_location_with_snapshot(): void
    {
        $location = StockLocation::factory()->create();
        $beer = Product::factory()->create(['is_stockable' => true, 'name' => 'Beer']);
        $coffee = Product::factory()->create(['is_stockable' => true, 'name' => 'Coffee']);

        $this->stockLedger->record(
            product: $beer,
            location: $location,
            quantity: 100,
            type: StockMovementType::Purchase,
        );
        $this->stockLedger->record(
            product: $coffee,
            location: $location,
            quantity: 50,
            type: StockMovementType::Purchase,
        );

        $snapshot = StockSnapshot::create([
            'stock_location_id' => $location->id,
            'snapshot_at' => now()->addSecond(),
        ]);
        StockSnapshotLine::create([
            'stock_snapshot_id' => $snapshot->id,
            'product_id' => $beer->id,
            'quantity' => 100,
        ]);
        StockSnapshotLine::create([
            'stock_snapshot_id' => $snapshot->id,
            'product_id' => $coffee->id,
            'quantity' => 50,
        ]);

        $stock = $this->stockLevels->forLocation($location);

        $beerStock = $stock->firstWhere('product_id', $beer->id);
        $this->assertEquals(100, $beerStock['quantity']);
        $coffeeStock = $stock->firstWhere('product_id', $coffee->id);
        $this->assertEquals(50, $coffeeStock['quantity']);
    }

    public function test_latest_snapshot_is_used(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 100,
            type: StockMovementType::Purchase,
        );

        $oldSnapshot = StockSnapshot::create([
            'stock_location_id' => $location->id,
            'snapshot_at' => now()->subHour(),
        ]);
        StockSnapshotLine::create([
            'stock_snapshot_id' => $oldSnapshot->id,
            'product_id' => $product->id,
            'quantity' => 100,
        ]);

        Carbon::setTestNow(Carbon::now()->addSecond());

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -20,
            type: StockMovementType::Sale,
        );

        Carbon::setTestNow(Carbon::now()->addSecond());

        $newSnapshot = StockSnapshot::create([
            'stock_location_id' => $location->id,
            'snapshot_at' => now(),
        ]);
        StockSnapshotLine::create([
            'stock_snapshot_id' => $newSnapshot->id,
            'product_id' => $product->id,
            'quantity' => 80,
        ]);

        Carbon::setTestNow(Carbon::now()->addSecond());

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 10,
            type: StockMovementType::Transfer,
        );

        $this->assertEquals(90, $this->stockLevels->forProduct($product, $location));

        Carbon::setTestNow();
    }

    public function test_product_without_snapshot_line_uses_zero_base(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $snapshot = StockSnapshot::create([
            'stock_location_id' => $location->id,
            'snapshot_at' => now()->subHour(),
        ]);

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 30,
            type: StockMovementType::Purchase,
        );

        $this->assertEquals(30, $this->stockLevels->forProduct($product, $location));
    }

    public function test_season_independence_stock_calculation_across_seasons(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();
        $seasonA = Season::factory()->create([
            'start_date' => now()->subMonths(6),
            'end_date' => now()->subMonths(3),
        ]);
        $seasonB = Season::factory()->create([
            'start_date' => now()->subMonths(2),
            'end_date' => now()->addMonths(1),
        ]);

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 100,
            type: StockMovementType::Purchase,
            seasonId: $seasonA->id,
        );

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -20,
            type: StockMovementType::Sale,
            seasonId: $seasonB->id,
        );

        $this->assertEquals(80, $this->stockLevels->forProduct($product, $location));
    }

    public function test_add_movement_with_zero_quantity(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $movement = $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 0,
            type: StockMovementType::Adjustment,
        );

        $this->assertDatabaseHas('stock_movements', [
            'id' => $movement->id,
            'quantity' => 0,
        ]);

        $this->assertEquals(0, $this->stockLevels->forProduct($product, $location));
    }
}
