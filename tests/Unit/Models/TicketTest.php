<?php

namespace Tests\Unit\Models;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\TicketItem;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class TicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_ticket_is_not_findable_after_soft_delete(): void
    {
        $ticket = Ticket::factory()->create();
        $ticketId = $ticket->id;

        $ticket->delete();

        $this->assertNull(Ticket::find($ticketId));
    }

    public function test_ticket_is_findable_with_trashed_after_soft_delete(): void
    {
        $ticket = Ticket::factory()->create();
        $ticketId = $ticket->id;

        $ticket->delete();

        $this->assertNotNull(Ticket::withTrashed()->find($ticketId));
    }

    public function test_ticket_belongs_to_operating_day(): void
    {
        $ticket = Ticket::factory()->create();

        $this->assertNotNull($ticket->operatingDay);
    }

    public function test_ticket_has_many_ticket_items(): void
    {
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->count(3)->create(['ticket_id' => $ticket->id]);

        $this->assertCount(3, $ticket->ticketItems);
    }

    public function test_ticket_items_are_soft_deleted_when_ticket_is_deleted(): void
    {
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->count(2)->create(['ticket_id' => $ticket->id]);

        $ticket->delete();

        $this->assertDatabaseCount('ticket_items', 2);
        $this->assertTrue($ticket->ticketItems()->withTrashed()->first()->trashed());
    }

    public function test_ticket_items_remain_soft_deleted_when_ticket_is_not_restored(): void
    {
        $ticket = Ticket::factory()->create();
        TicketItem::factory()->count(2)->create(['ticket_id' => $ticket->id]);

        $ticket->delete();

        $this->assertTrue($ticket->ticketItems()->withTrashed()->first()->trashed());
    }

    public function test_ticket_cannot_be_restored_after_soft_delete(): void
    {
        $ticket = Ticket::factory()->create();

        $ticket->delete();

        $this->expectException(LogicException::class);
        $ticket->restore();
    }

    public function test_ticket_cannot_be_permanently_deleted(): void
    {
        $ticket = Ticket::factory()->create();

        $this->expectException(LogicException::class);
        $ticket->forceDelete();
    }

    public function test_ticket_belongs_to_stock_location(): void
    {
        $ticket = Ticket::factory()->create();

        $this->assertInstanceOf(StockLocation::class, $ticket->stockLocation);
    }

    public function test_ticket_has_many_stock_movements(): void
    {
        $ticket = Ticket::factory()->create();
        StockMovement::factory()->count(2)->create([
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);

        $this->assertCount(2, $ticket->stockMovements);
    }

    public function test_stock_movements_survive_ticket_soft_deletion(): void
    {
        $stockService = new StockService;
        $location = StockLocation::factory()->create();
        $product = Product::factory()->create(['is_stockable' => true]);
        $ticket = Ticket::factory()->create([
            'stock_location_id' => $location->id,
        ]);

        $stockService->addMovement(
            product: $product,
            location: $location,
            quantity: -3,
            type: StockMovementType::Sale,
            reference: $ticket,
        );

        $this->assertDatabaseCount('stock_movements', 1);

        $ticket->delete();

        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_movements', [
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);
    }
}
