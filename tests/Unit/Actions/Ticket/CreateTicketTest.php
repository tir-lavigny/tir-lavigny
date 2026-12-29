<?php

namespace Tests\Unit\Actions\Ticket;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Tickets\CreateTicket;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\TicketStock;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use Carbon\Carbon;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class CreateTicketTest extends TestCase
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

    private function createProduct(Category $category): Product
    {
        return Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 5.00,
        ]);
    }

    public function test_execute_creates_ticket(): void
    {
        Log::spy();

        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = $this->createProduct($category);
        $location = StockLocation::factory()->create();

        $action = $this->app->make(CreateTicket::class);

        $ticket = $action->execute($day, [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'operating_day_id' => $day->id,
            'payment_method' => 'cash',
            'total_cents' => 1000,
        ]);
        $this->assertDatabaseHas('ticket_items', [
            'ticket_id' => $ticket->id,
            'product_id' => $product->id,
            'quantity' => 2,
        ]);

        Log::shouldHaveReceived('info')->withArgs(
            fn (string $message, array $context): bool => $message === 'Ticket created'
                && $context['ticket_id'] === $ticket->id
                && $context['operating_day_id'] === $day->id
                && (float) $context['total'] === 10.0
                && $context['item_count'] === 1
        );
    }

    public function test_execute_creates_ticket_items(): void
    {
        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = $this->createProduct($category);
        $location = StockLocation::factory()->create();

        $data = [
            'payment_method' => 'twint',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ];

        $this->app->make(CreateTicket::class)->execute($day, $data);

        $this->assertDatabaseCount('ticket_items', 2);
    }

    public function test_execute_recalculates_day_totals(): void
    {
        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = $this->createProduct($category);
        $location = StockLocation::factory()->create();

        $data = [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ];

        $this->app->make(CreateTicket::class)->execute($day, $data);

        $day->refresh();
        $this->assertEquals('10.00', $day->total_cash);
    }

    public function test_execute_deducts_stock_when_location_provided(): void
    {
        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = $this->createProduct($category);
        $location = StockLocation::factory()->create();

        $data = [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
        ];

        $ticket = $this->app->make(CreateTicket::class)->execute($day, $data);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => -3,
            'type' => StockMovementType::Sale,
            'reference_type' => (new Ticket)->getMorphClass(),
            'reference_id' => $ticket->id,
        ]);
    }

    public function test_execute_deducts_stock_for_multiple_items(): void
    {
        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product1 = $this->createProduct($category);
        $product2 = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 3.00,
        ]);
        $location = StockLocation::factory()->create();

        $data = [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [
                ['product_id' => $product1->id, 'quantity' => 3],
                ['product_id' => $product2->id, 'quantity' => 1],
            ],
        ];

        $ticket = $this->app->make(CreateTicket::class)->execute($day, $data);

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product1->id,
            'quantity' => -3,
            'type' => StockMovementType::Sale,
            'reference_id' => $ticket->id,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product2->id,
            'quantity' => -1,
            'type' => StockMovementType::Sale,
            'reference_id' => $ticket->id,
        ]);
    }

    public function test_execute_does_not_deduct_stock_for_non_stockable_product(): void
    {
        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = $this->createProduct($category);
        $product->update(['is_stockable' => false]);
        $location = StockLocation::factory()->create();

        $data = [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => 3]],
        ];

        $this->app->make(CreateTicket::class)->execute($day, $data);

        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_execute_rolls_back_on_failure(): void
    {
        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = $this->createProduct($category);
        $location = StockLocation::factory()->create();

        $this->mock(TicketStock::class)->shouldReceive('deduct')->andThrow(new Exception('failure'));

        try {
            $this->app->make(CreateTicket::class)->execute($day, [
                'payment_method' => 'cash',
                'sold_at' => now()->toDateTimeString(),
                'stock_location_id' => $location->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ]);
            $this->fail('The failure was swallowed.');
        } catch (Exception $e) {
            $this->assertSame('failure', $e->getMessage());
        }

        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('ticket_items', 0);
    }
}
