<?php

namespace Tests\Feature\Concurrency;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Tickets\CreateTicket;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Stock\Actions\CompactStockHistory;
use App\Domains\Stock\Actions\CreateStockCount;
use App\Domains\Stock\Enums\StockCountType;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use PHPUnit\Framework\Attributes\Group;

#[Group('concurrency')]
class StockConcurrencyTest extends ConcurrencyTestCase
{
    private OperatingDay $day;

    private StockLocation $location;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->day = OperatingDay::factory()->create([
            'date' => now('Europe/Zurich')->toDateString(),
            'season_id' => Season::factory()->create(['initial_balance_cents' => 0])->id,
        ]);
        $this->location = StockLocation::factory()->create(['active' => true]);
        $this->product = Product::factory()->create(['is_stockable' => true, 'name' => 'Beer']);
        app(StockLedger::class)->record($this->product, $this->location, 20, StockMovementType::Initial);
    }

    public function test_compaction_counts_a_sale_recorded_meanwhile(): void
    {
        $results = $this->runWhileLocked($this->location, <<<'PHP'
app(App\Domains\Stock\Actions\CompactStockHistory::class)->execute(App\Domains\Stock\Models\StockLocation::findOrFail((int) $argv[1]));
PHP, [[(string) $this->location->id]], fn () => app(CreateTicket::class)->execute($this->day, $this->ticketData()));

        $this->assertSame(['ok'], $results);
        $this->assertSame([19, 0], [$this->stockOnHand(), StockMovement::count()]);
    }

    public function test_sale_waits_for_the_end_of_a_compaction(): void
    {
        $results = $this->runWhileLocked($this->location, <<<'PHP'
app(App\Domains\Register\Actions\Tickets\CreateTicket::class)->execute(
    App\Domains\Register\Models\OperatingDay::findOrFail((int) $argv[1]),
    json_decode($argv[2], true),
);
PHP, [[(string) $this->day->id, json_encode($this->ticketData())]], fn () => app(CompactStockHistory::class)->execute($this->location));

        $this->assertSame(['ok'], $results);
        $this->assertSame([19, 1], [$this->stockOnHand(), StockMovement::count()]);
    }

    public function test_simultaneous_transfers_cannot_take_more_than_the_stock(): void
    {
        $destination = StockLocation::factory()->create(['active' => true]);
        $worker = [(string) $this->location->id, (string) $destination->id, (string) $this->product->id];

        $results = $this->runWhileLocked($this->location, <<<'PHP'
app(App\Domains\Stock\Actions\CreateStockTransfer::class)->execute(
    null,
    App\Domains\Stock\Models\StockLocation::findOrFail((int) $argv[1]),
    App\Domains\Stock\Models\StockLocation::findOrFail((int) $argv[2]),
    collect([['product_id' => (int) $argv[3], 'quantity' => 15]]),
);
PHP, [$worker, $worker]);

        $this->assertSame(['Insufficient stock for product "Beer": available 5, requested 15.', 'ok'], $results);
        $this->assertSame(5, $this->stockOnHand());
    }

    public function test_count_is_completed_only_once(): void
    {
        $count = app(CreateStockCount::class)->execute(null, $this->location, StockCountType::Adjustment, collect([$this->product]));
        $worker = [(string) $count->id, (string) $this->product->id];

        $results = $this->runWhileLocked($this->location, <<<'PHP'
app(App\Domains\Stock\Actions\CompleteStockCount::class)->execute(
    App\Domains\Stock\Models\StockCount::findOrFail((int) $argv[1]),
    [(int) $argv[2] => 18],
);
PHP, [$worker, $worker]);

        $this->assertSame(["Stock count #{$count->id} has already been completed.", 'ok'], $results);
        $this->assertSame([18, 1], [$this->stockOnHand(), StockMovement::where('type', StockMovementType::Adjustment)->count()]);
    }

    private function stockOnHand(): int
    {
        return app(StockLevels::class)->forProduct($this->product, $this->location);
    }

    /** @return array<string, mixed> */
    private function ticketData(): array
    {
        return [
            'payment_method' => 'cash',
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $this->location->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        ];
    }
}
