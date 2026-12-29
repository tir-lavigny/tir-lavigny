<?php

namespace Tests\Unit\Actions\Ticket;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Tickets\CreateTicket;
use App\Domains\Register\Actions\Tickets\RefundTicket;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\SeasonCashLedger;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use Carbon\Carbon;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class RefundTicketTest extends TestCase
{
    use RefreshDatabase;

    private function createOpenDay(): OperatingDay
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);

        return OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
            'total_cash' => 0,
            'total_twint' => 0,
        ]);
    }

    public function test_execute_soft_deletes_ticket(): void
    {
        Log::spy();

        $day = $this->createOpenDay();
        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 25.00,
            'stock_location_id' => $location->id,
        ]);

        $day->update(['total_cash' => 25.00, 'total_twint' => 0]);

        $action = $this->app->make(RefundTicket::class);
        $action->execute($ticket);

        $this->assertSoftDeleted('tickets', ['id' => $ticket->id]);

        Log::shouldHaveReceived('info')->withArgs(
            fn (string $message, array $context): bool => $message === 'Ticket refunded'
                && $context['ticket_id'] === $ticket->id
                && $context['operating_day_id'] === $day->id
                && (float) $context['total'] === 25.0
        );
    }

    public function test_execute_recalculates_day_totals(): void
    {
        $day = $this->createOpenDay();
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 50.00,
        ]);

        $day->update(['total_cash' => 50.00, 'total_twint' => 0]);

        $this->app->make(RefundTicket::class)->execute($ticket);

        $day->refresh();
        $this->assertEquals('0.00', $day->total_cash);
    }

    public function test_execute_creates_compensating_stock_movements(): void
    {
        $day = $this->createOpenDay();
        $product = Product::factory()->create();
        $location = StockLocation::factory()->create();

        $data = [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
        ];

        $ticket = $this->app->make(CreateTicket::class)->execute($day, $data);

        $this->app->make(RefundTicket::class)->execute($ticket);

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

    public function test_execute_does_not_create_stock_movements_when_no_movements(): void
    {
        $day = $this->createOpenDay();
        $location = StockLocation::factory()->create();
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 50.00,
            'stock_location_id' => $location->id,
        ]);

        $this->app->make(RefundTicket::class)->execute($ticket);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_execute_rolls_back_on_failure(): void
    {
        $day = $this->createOpenDay();
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 25.00,
        ]);

        $this->mock(SeasonCashLedger::class)->shouldReceive('refreshClosingBalances')->andThrow(new Exception('failure'));

        try {
            $this->app->make(RefundTicket::class)->execute($ticket);
            $this->fail('The failure was swallowed.');
        } catch (Exception $e) {
            $this->assertSame('failure', $e->getMessage());
        }

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'deleted_at' => null,
        ]);
    }
}
