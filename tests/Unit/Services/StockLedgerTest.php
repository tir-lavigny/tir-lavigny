<?php

namespace Tests\Unit\Services;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Services\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class StockLedgerTest extends TestCase
{
    use RefreshDatabase;

    private StockLedger $stockLedger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockLedger = new StockLedger;
    }

    public function test_add_movement_creates_stock_movement(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();
        $season = Season::factory()->create();

        $movement = $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 10,
            type: StockMovementType::Purchase,
            seasonId: $season->id,
            reason: 'Initial stock',
        );

        $this->assertDatabaseHas('stock_movements', [
            'id' => $movement->id,
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => 10,
            'type' => StockMovementType::Purchase,
            'season_id' => $season->id,
            'reason' => 'Initial stock',
        ]);
    }

    public function test_add_movement_with_reference(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create();

        $movement = $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -3,
            type: StockMovementType::Sale,
            reference: $ticket,
        );

        $this->assertDatabaseHas('stock_movements', [
            'id' => $movement->id,
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);
    }

    public function test_add_movement_with_null_reference(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $movement = $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: 5,
            type: StockMovementType::Initial,
        );

        $this->assertDatabaseHas('stock_movements', [
            'id' => $movement->id,
            'reference_type' => null,
            'reference_id' => null,
        ]);
    }

    public function test_revert_creates_compensating_movement(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();
        $season = Season::factory()->create();

        $original = $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -3,
            type: StockMovementType::Sale,
            seasonId: $season->id,
            reason: 'Sale',
        );

        $reversal = $this->stockLedger->reverse($original);

        $this->assertDatabaseHas('stock_movements', [
            'id' => $reversal->id,
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => 3,
            'type' => StockMovementType::Reversal,
            'season_id' => $season->id,
            'reason' => "Reversal of stock movement #{$original->id}",
        ]);
    }

    public function test_revert_preserves_reference(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create();

        $original = $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -5,
            type: StockMovementType::Sale,
            reference: $ticket,
        );

        $reversal = $this->stockLedger->reverse($original);

        $this->assertDatabaseHas('stock_movements', [
            'id' => $reversal->id,
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);
    }

    public function test_revert_does_not_modify_original(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $original = $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -3,
            type: StockMovementType::Sale,
            reason: 'Sale',
        );

        $this->stockLedger->reverse($original);

        $original->refresh();

        $this->assertEquals(-3, $original->quantity);
        $this->assertEquals(StockMovementType::Sale, $original->type);
        $this->assertEquals('Sale', $original->reason);
    }

    public function test_revert_throws_when_already_reversed(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $original = $this->stockLedger->record(
            product: $product,
            location: $location,
            quantity: -3,
            type: StockMovementType::Sale,
        );

        $this->stockLedger->reverse($original);

        $this->expectException(LogicException::class);
        $this->stockLedger->reverse($original);
    }
}
