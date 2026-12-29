<?php

namespace Tests\Unit\Actions\Stock;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Stock\Actions\CreateStockTransfer;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Exceptions\StockTransferInsufficientStock;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockTransfer;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use LogicException;
use Tests\TestCase;

class CreateStockTransferTest extends TestCase
{
    use RefreshDatabase;

    private CreateStockTransfer $action;

    private StockLedger $stockLedger;

    private StockLevels $stockLevels;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockLedger = new StockLedger;
        $this->stockLevels = new StockLevels;
        $this->action = new CreateStockTransfer($this->stockLedger, $this->stockLevels);
    }

    public function test_creates_transfer(): void
    {
        Log::spy();

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 20,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $transfer = $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 10]]),
            reason: 'Restock',
        );

        $this->assertDatabaseHas('stock_transfers', [
            'id' => $transfer->id,
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'season_id' => $season->id,
            'reason' => 'Restock',
        ]);

        Log::shouldHaveReceived('info')->withArgs(
            fn (string $message, array $context): bool => $message === 'Stock transfer created'
                && $context['stock_transfer_id'] === $transfer->id
                && $context['from_location_id'] === $from->id
                && $context['to_location_id'] === $to->id
                && $context['line_count'] === 1
                && $context['total_quantity'] === 10
        );
    }

    public function test_creates_transfer_lines(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 20,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $transfer = $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 10]]),
        );

        $this->assertDatabaseHas('stock_transfer_lines', [
            'stock_transfer_id' => $transfer->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);
    }

    public function test_source_receives_negative_movement(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 20,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 10]]),
        );

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $from->id,
            'quantity' => -10,
            'type' => StockMovementType::Transfer,
        ]);
    }

    public function test_destination_receives_positive_movement(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 20,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 10]]),
        );

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $to->id,
            'quantity' => 10,
            'type' => StockMovementType::Transfer,
        ]);
    }

    public function test_both_movements_reference_same_transfer(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 20,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $transfer = $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 10]]),
        );

        $movements = StockMovement::where('reference_type', (new StockTransfer)->getMorphClass())
            ->where('reference_id', $transfer->id)
            ->get();

        $this->assertCount(2, $movements);
        $this->assertTrue($movements->contains('stock_location_id', $from->id));
        $this->assertTrue($movements->contains('stock_location_id', $to->id));
    }

    public function test_movement_type_is_transfer(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 20,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 10]]),
        );

        $movements = StockMovement::where('product_id', $product->id)
            ->where('type', StockMovementType::Transfer)
            ->get();

        $this->assertCount(2, $movements);
        $movements->each(function (StockMovement $m) {
            $this->assertEquals(StockMovementType::Transfer, $m->type);
        });
    }

    public function test_source_stock_allowed_to_become_negative(): void
    {
        $this->expectException(StockTransferInsufficientStock::class);

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 2,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 5]]),
        );
    }

    public function test_transfer_rejected_when_source_has_insufficient_recorded_stock(): void
    {
        $this->expectException(StockTransferInsufficientStock::class);

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 5]]),
        );
    }

    public function test_sufficient_stock_allows_transfer(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 10,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $transfer = $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 10]]),
        );

        $this->assertNotNull($transfer->id);
        $this->assertEquals(0, $this->stockLevels->forProduct($product, $from));
        $this->assertEquals(10, $this->stockLevels->forProduct($product, $to));
    }

    public function test_exact_available_stock_leaves_source_at_zero(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 7,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 7]]),
        );

        $this->assertEquals(0, $this->stockLevels->forProduct($product, $from));
    }

    public function test_insufficient_positive_stock_is_rejected(): void
    {
        $this->expectException(StockTransferInsufficientStock::class);

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 10,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 11]]),
        );
    }

    public function test_zero_stock_rejects_any_transfer(): void
    {
        $this->expectException(StockTransferInsufficientStock::class);

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 1]]),
        );
    }

    public function test_negative_stock_rejects_any_transfer(): void
    {
        $this->expectException(StockTransferInsufficientStock::class);

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: -3,
            type: StockMovementType::Sale,
            seasonId: $season->id,
        );

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 1]]),
        );
    }

    public function test_multiple_product_transfer_one_insufficient_rejects_entire_transfer(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $beer = Product::factory()->create(['is_stockable' => true]);
        $coffee = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $beer,
            location: $from,
            quantity: 20,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->stockLedger->record(
            product: $coffee,
            location: $from,
            quantity: 5,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $movementsBefore = StockMovement::count();

        try {
            $this->action->execute(
                seasonId: $season->id,
                fromLocation: $from,
                toLocation: $to,
                items: collect([
                    ['product_id' => $beer->id, 'quantity' => 15],
                    ['product_id' => $coffee->id, 'quantity' => 10],
                ]),
            );
            $this->fail('Expected StockTransferInsufficientStock for insufficient stock');
        } catch (StockTransferInsufficientStock $e) {
            $this->assertEquals($coffee->id, $e->product->id);
            $this->assertEquals(5, $e->available);
            $this->assertEquals(10, $e->requested);
        }

        $this->assertEquals($movementsBefore, StockMovement::count());
        $this->assertDatabaseCount('stock_transfers', 0);
    }

    public function test_sales_and_losses_can_still_create_negative_stock(): void
    {
        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 5,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -3,
            type: StockMovementType::Sale,
            seasonId: $season->id,
        );

        $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -5,
            type: StockMovementType::Loss,
            seasonId: $season->id,
        );

        $this->assertEquals(-3, $this->stockLevels->forProduct($product, $location));
    }

    public function test_adjustment_resolving_negative_stock_allows_transfers_again(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: -3,
            type: StockMovementType::Sale,
            seasonId: $season->id,
        );

        $this->assertEquals(-3, $this->stockLevels->forProduct($product, $from));

        try {
            $this->action->execute(
                seasonId: $season->id,
                fromLocation: $from,
                toLocation: $to,
                items: collect([['product_id' => $product->id, 'quantity' => 1]]),
            );
            $this->fail('Expected StockTransferInsufficientStock for insufficient stock');
        } catch (StockTransferInsufficientStock $e) {
            $this->assertEquals($product->id, $e->product->id);
            $this->assertEquals(-3, $e->available);
            $this->assertEquals(1, $e->requested);
        }

        $this->stockLedger->record(
            product: $product,
            location: $from,
            quantity: 5,
            type: StockMovementType::Adjustment,
            seasonId: $season->id,
        );

        $this->assertEquals(2, $this->stockLevels->forProduct($product, $from));

        $transfer = $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 2]]),
        );

        $this->assertNotNull($transfer->id);
        $this->assertEquals(0, $this->stockLevels->forProduct($product, $from));
        $this->assertEquals(2, $this->stockLevels->forProduct($product, $to));
    }

    public function test_source_and_destination_cannot_be_the_same(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('different');

        $season = Season::factory()->create();
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create();

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $location,
            toLocation: $location,
            items: collect([['product_id' => $product->id, 'quantity' => 5]]),
        );
    }

    public function test_inactive_source_location_is_rejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('inactive');

        $season = Season::factory()->create();
        $from = StockLocation::factory()->inactive()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create();

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 5]]),
        );
    }

    public function test_inactive_destination_location_is_rejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('inactive');

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->inactive()->create();
        $product = Product::factory()->create();

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 5]]),
        );
    }

    public function test_non_stockable_product_is_rejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('not stockable');

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => false]);

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 5]]),
        );
    }

    public function test_invalid_transfer_does_not_partially_mutate_ledger(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $validProduct = Product::factory()->create(['is_stockable' => true]);
        $nonStockableProduct = Product::factory()->create(['is_stockable' => false]);

        $this->stockLedger->record(
            product: $validProduct,
            location: $from,
            quantity: 20,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $movementsBefore = StockMovement::count();

        try {
            $this->action->execute(
                seasonId: $season->id,
                fromLocation: $from,
                toLocation: $to,
                items: collect([
                    ['product_id' => $validProduct->id, 'quantity' => 10],
                    ['product_id' => $nonStockableProduct->id, 'quantity' => 5],
                ]),
            );
            $this->fail('Expected LogicException for non-stockable product');
        } catch (LogicException $e) {
            $this->assertStringContainsString('not stockable', $e->getMessage());
        }

        $this->assertEquals($movementsBefore, StockMovement::count());
        $this->assertDatabaseCount('stock_transfers', 0);
    }

    public function test_transfer_with_multiple_products(): void
    {
        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $beer = Product::factory()->create(['is_stockable' => true]);
        $coffee = Product::factory()->create(['is_stockable' => true]);

        $this->stockLedger->record(
            product: $beer,
            location: $from,
            quantity: 30,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $this->stockLedger->record(
            product: $coffee,
            location: $from,
            quantity: 15,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
        );

        $transfer = $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([
                ['product_id' => $beer->id, 'quantity' => 20],
                ['product_id' => $coffee->id, 'quantity' => 10],
            ]),
            reason: 'Restock bar',
        );

        $this->assertDatabaseCount('stock_transfer_lines', 2);
        $this->assertDatabaseCount('stock_movements', 6);

        $this->assertEquals(10, $this->stockLevels->forProduct($beer, $from));
        $this->assertEquals(20, $this->stockLevels->forProduct($beer, $to));
        $this->assertEquals(5, $this->stockLevels->forProduct($coffee, $from));
        $this->assertEquals(10, $this->stockLevels->forProduct($coffee, $to));
    }

    public function test_duplicate_products_are_rejected(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('duplicate');

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([
                ['product_id' => $product->id, 'quantity' => 5],
                ['product_id' => $product->id, 'quantity' => 3],
            ]),
        );
    }

    public function test_quantity_must_be_greater_than_zero(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('greater than zero');

        $season = Season::factory()->create();
        $from = StockLocation::factory()->create();
        $to = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);

        $this->action->execute(
            seasonId: $season->id,
            fromLocation: $from,
            toLocation: $to,
            items: collect([['product_id' => $product->id, 'quantity' => 0]]),
        );
    }
}
