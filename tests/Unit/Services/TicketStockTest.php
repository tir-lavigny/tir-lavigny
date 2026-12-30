<?php

namespace Tests\Unit\Services;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\TicketStock;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Services\StockLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TicketStockTest extends TestCase
{
    use RefreshDatabase;

    private TicketStock $ticketStock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ticketStock = new TicketStock(new StockLedger);
    }

    public function test_deduct_for_ticket_creates_sale_movements(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price' => 5.00,
            'subtotal' => 15.00,
        ]);

        $this->ticketStock->deduct($ticket);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => -3,
            'type' => StockMovementType::Sale,
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);
    }

    public function test_deduct_for_ticket_skips_non_stockable_products(): void
    {
        $product = Product::factory()->create(['is_stockable' => false]);
        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price' => 5.00,
            'subtotal' => 15.00,
        ]);

        $this->ticketStock->deduct($ticket);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_reverse_for_ticket_creates_return_movements(): void
    {
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price' => 5.00,
            'subtotal' => 15.00,
        ]);

        $this->ticketStock->deduct($ticket);

        $this->ticketStock->restore($ticket);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => 3,
            'type' => StockMovementType::Reversal,
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => -3,
            'type' => StockMovementType::Sale,
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);
    }

    public function test_reverse_for_ticket_creates_no_movements_when_none_exist(): void
    {
        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $this->ticketStock->restore($ticket);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_deduct_for_ticket_deducts_stockable_children_of_non_stockable_product(): void
    {
        $parent = Product::factory()->create(['is_stockable' => false]);
        $child = Product::factory()->create(['is_stockable' => true]);
        $parent->childProducts()->attach($child->id, ['quantity' => 12]);

        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $parent->id,
            'quantity' => 1,
            'unit_price' => 10.00,
            'subtotal' => 10.00,
        ]);

        $this->ticketStock->deduct($ticket);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $child->id,
            'stock_location_id' => $location->id,
            'quantity' => -12,
            'type' => StockMovementType::Sale,
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_deduct_for_ticket_scales_child_quantity_by_ticket_item_quantity(): void
    {
        $parent = Product::factory()->create(['is_stockable' => false]);
        $child = Product::factory()->create(['is_stockable' => true]);
        $parent->childProducts()->attach($child->id, ['quantity' => 12]);

        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $parent->id,
            'quantity' => 3,
            'unit_price' => 10.00,
            'subtotal' => 30.00,
        ]);

        $this->ticketStock->deduct($ticket);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $child->id,
            'quantity' => -36,
        ]);
    }

    public function test_deduct_for_ticket_deducts_children_not_parent_when_parent_also_stockable(): void
    {
        $parent = Product::factory()->create(['is_stockable' => true]);
        $child = Product::factory()->create(['is_stockable' => true]);
        $parent->childProducts()->attach($child->id, ['quantity' => 6]);

        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $parent->id,
            'quantity' => 1,
            'unit_price' => 10.00,
            'subtotal' => 10.00,
        ]);

        $this->ticketStock->deduct($ticket);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $child->id,
            'quantity' => -6,
        ]);

        $this->assertDatabaseMissing('stock_movements', [
            'product_id' => $parent->id,
        ]);
    }

    public function test_deduct_for_ticket_deducts_parent_when_children_are_non_stockable(): void
    {
        $parent = Product::factory()->create(['is_stockable' => true]);
        $child = Product::factory()->create(['is_stockable' => false]);
        $parent->childProducts()->attach($child->id, ['quantity' => 12]);

        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $parent->id,
            'quantity' => 2,
            'unit_price' => 10.00,
            'subtotal' => 20.00,
        ]);

        $this->ticketStock->deduct($ticket);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $parent->id,
            'quantity' => -2,
        ]);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_deduct_for_ticket_multiple_stockable_children(): void
    {
        $parent = Product::factory()->create(['is_stockable' => false]);
        $child1 = Product::factory()->create(['is_stockable' => true]);
        $child2 = Product::factory()->create(['is_stockable' => true]);
        $parent->childProducts()->attach([
            $child1->id => ['quantity' => 12],
            $child2->id => ['quantity' => 6],
        ]);

        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $parent->id,
            'quantity' => 2,
            'unit_price' => 10.00,
            'subtotal' => 20.00,
        ]);

        $this->ticketStock->deduct($ticket);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $child1->id,
            'quantity' => -24,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $child2->id,
            'quantity' => -12,
        ]);

        $this->assertDatabaseCount('stock_movements', 2);
    }

    public function test_reverse_for_ticket_reverses_child_product_movements(): void
    {
        $parent = Product::factory()->create(['is_stockable' => false]);
        $child = Product::factory()->create(['is_stockable' => true]);
        $parent->childProducts()->attach($child->id, ['quantity' => 12]);

        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $ticket->ticketItems()->create([
            'product_id' => $parent->id,
            'quantity' => 1,
            'unit_price' => 10.00,
            'subtotal' => 10.00,
        ]);

        $this->ticketStock->deduct($ticket);
        $this->ticketStock->restore($ticket);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $child->id,
            'quantity' => 12,
            'type' => StockMovementType::Reversal,
        ]);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $child->id,
            'quantity' => -12,
            'type' => StockMovementType::Sale,
        ]);
    }
}
