<?php

namespace Tests\Unit\Actions\Stock;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Stock\Actions\CompleteStockCount;
use App\Domains\Stock\Enums\StockCountType;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Exceptions\StockCountAlreadyCompleted;
use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockCountLine;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class CompleteStockCountTest extends TestCase
{
    use RefreshDatabase;

    private CompleteStockCount $action;

    private StockLedger $stockLedger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockLedger = new StockLedger;
        $this->action = new CompleteStockCount($this->stockLedger, new StockLevels);
    }

    private function createOpenCount(StockLocation $location, Season $season): StockCount
    {
        return StockCount::create([
            'season_id' => $season->id,
            'stock_location_id' => $location->id,
            'type' => StockCountType::Adjustment,
            'status' => 'pending',
        ]);
    }

    private function countLine(StockCount $count, Product $product, int $stock): void
    {
        $this->stockLedger->record($product, $count->stockLocation, $stock, StockMovementType::Initial);

        StockCountLine::create([
            'stock_count_id' => $count->id,
            'product_id' => $product->id,
            'expected_quantity' => $stock,
        ]);
    }

    public function test_positive_difference_creates_positive_adjustment(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: 10);

        $this->action->execute($count, [$product->id => 15]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => 5,
            'type' => StockMovementType::Adjustment,
            'reference_type' => (new StockCount)->getMorphClass(),
            'reference_id' => $count->id,
        ]);
    }

    public function test_negative_difference_creates_negative_adjustment(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: 10);

        $this->action->execute($count, [$product->id => 7]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => -3,
            'type' => StockMovementType::Adjustment,
        ]);
    }

    public function test_zero_difference_creates_no_movement(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: 10);

        $this->action->execute($count, [$product->id => 10]);

        $this->assertDatabaseMissing('stock_movements', ['type' => StockMovementType::Adjustment]);
    }

    public function test_movement_references_the_stock_count(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: 5);

        $this->action->execute($count, [$product->id => 8]);

        $movement = StockMovement::where('reference_type', (new StockCount)->getMorphClass())
            ->where('reference_id', $count->id)
            ->first();

        $this->assertNotNull($movement);
        $this->assertEquals($location->id, $movement->stock_location_id);
        $this->assertEquals($season->id, $movement->season_id);
    }

    public function test_count_becomes_completed(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: 10);

        $this->action->execute($count, [$product->id => 10]);

        $count->refresh();
        $this->assertEquals('completed', $count->status);
        $this->assertNotNull($count->completed_at);
    }

    public function test_completed_count_cannot_be_completed_again(): void
    {
        $this->expectException(StockCountAlreadyCompleted::class);

        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = StockCount::factory()->completed()->create([
            'season_id' => $season->id,
            'stock_location_id' => $location->id,
        ]);

        $this->countLine($count, $product, stock: 10);

        $this->action->execute($count, [$product->id => 10]);
    }

    public function test_all_lines_must_be_counted(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('has not been counted yet');

        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: 10);

        $this->action->execute($count, []);
    }

    public function test_existing_movements_remain_untouched(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: 20);

        $this->action->execute($count, [$product->id => 18]);

        $initialMovement = StockMovement::where('product_id', $product->id)
            ->where('stock_location_id', $location->id)
            ->where('type', StockMovementType::Initial)
            ->first();

        $this->assertEquals(20, $initialMovement->quantity);
    }

    public function test_zero_counted_quantity_creates_adjustment(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: 10);

        $this->action->execute($count, [$product->id => 0]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => -10,
            'type' => StockMovementType::Adjustment,
        ]);
    }

    public function test_negative_expected_and_counted_quantities(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $count = $this->createOpenCount($location, $season);

        $this->countLine($count, $product, stock: -3);

        $this->action->execute($count, [$product->id => -2]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => 1,
            'type' => StockMovementType::Adjustment,
        ]);

        $this->assertEquals(1, StockMovement::where('product_id', $product->id)
            ->where('stock_location_id', $location->id)
            ->where('type', StockMovementType::Adjustment)
            ->sum('quantity'));
    }

    public function test_line_shows_the_stock_it_was_compared_with(): void
    {
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);
        $count = $this->createOpenCount($location, Season::factory()->create());
        $this->countLine($count, $product, stock: 20);
        $this->stockLedger->record($product, $location, -2, StockMovementType::Sale);

        $this->action->execute($count, [$product->id => 17]);

        $line = $count->stockCountLines()->firstOrFail();
        $this->assertSame([18, 17], [$line->expected_quantity, $line->counted_quantity]);
        $this->assertSame(17, (new StockLevels)->forProduct($product, $location));
    }
}
