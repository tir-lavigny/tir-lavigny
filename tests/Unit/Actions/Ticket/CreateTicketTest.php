<?php

namespace Tests\Unit\Actions\Ticket;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Tickets\CreateTicket;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Services\TicketCalculator;
use App\Domains\Register\Services\TicketService;
use App\Domains\Stock\Models\StockLocation;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use Tests\TestCase;

class CreateTicketTest extends TestCase
{
    use RefreshDatabase;

    private TicketCalculator $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = $this->app->make(TicketCalculator::class);
    }

    private function makePayload(array $data): array
    {
        return $data;
    }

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

        $ticket = $action->execute($this->makePayload([
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ]), $day, $this->calculator);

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

    public function test_execute_delegates_to_ticket_service(): void
    {
        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = $this->createProduct($category);
        $location = StockLocation::factory()->create();

        $payload = $this->makePayload([
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $location->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ]);

        $service = $this->app->make(TicketService::class);
        $spy = Mockery::mock(TicketService::class)->makePartial();
        $spy->shouldReceive('create')
            ->andReturnUsing(fn ($r, $d, $c) => $service->create($r, $d, $c));

        $action = new CreateTicket($spy);
        $ticket = $action->execute($payload, $day, $this->calculator);

        $spy->shouldHaveReceived('create')->with($payload, $day, $this->calculator);
        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'operating_day_id' => $day->id,
            'payment_method' => 'cash',
            'total_cents' => 500,
        ]);
    }

    public function test_execute_rolls_back_on_failure(): void
    {
        $day = $this->createOpenDay();
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = $this->createProduct($category);
        $location = StockLocation::factory()->create();

        $spy = Mockery::mock(TicketService::class);
        $spy->shouldReceive('create')->andReturnUsing(function ($r, $d, $c) use ($day, $location) {
            Ticket::create([
                'total' => 5.00,
                'payment_method' => 'cash',
                'operating_day_id' => $day->id,
                'sold_at' => now()->toDateTimeString(),
                'stock_location_id' => $location->id,
            ]);
            throw new \Exception('failure');
        });

        $action = new CreateTicket($spy);

        try {
            $action->execute($this->makePayload([
                'payment_method' => 'cash',
                'operating_day_id' => $day->id,
                'sold_at' => now()->toDateTimeString(),
                'stock_location_id' => $location->id,
                'items' => [['product_id' => $product->id, 'quantity' => 1]],
            ]), $day, $this->calculator);
        } catch (\Exception $e) {
            $this->assertSame('failure', $e->getMessage());
        }

        $this->assertDatabaseCount('tickets', 0);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }
}
