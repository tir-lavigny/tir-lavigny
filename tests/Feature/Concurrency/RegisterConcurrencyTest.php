<?php

namespace Tests\Feature\Concurrency;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Days\CloseDay;
use App\Domains\Register\Actions\Tickets\CreateTicket;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\TicketItem;
use App\Domains\Register\Models\Voucher;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use App\Models\Member;
use PHPUnit\Framework\Attributes\Group;

#[Group('concurrency')]
class RegisterConcurrencyTest extends ConcurrencyTestCase
{
    private const string SELL = <<<'PHP'
app(App\Domains\Register\Actions\Tickets\CreateTicket::class)->execute(
    App\Domains\Register\Models\OperatingDay::findOrFail((int) $argv[1]),
    json_decode($argv[2], true),
);
PHP;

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
        $this->location = StockLocation::factory()->create();
        $this->product = Product::factory()->create(['is_stockable' => true, 'unit_price_cents' => 500]);
        app(StockLedger::class)->record($this->product, $this->location, 20, StockMovementType::Initial);
    }

    public function test_day_total_counts_simultaneous_tickets(): void
    {
        $sale = [(string) $this->day->id, json_encode($this->ticketData())];

        $results = $this->runWhileLocked($this->day, self::SELL, [$sale, $sale]);

        $this->assertSame(['ok', 'ok'], $results);
        $this->assertSame(1000, $this->day->refresh()->total_cash_cents);
    }

    public function test_ticket_is_refused_when_the_day_is_closed_meanwhile(): void
    {
        $results = $this->runWhileLocked(
            $this->day,
            self::SELL,
            [[(string) $this->day->id, json_encode($this->ticketData())]],
            fn () => app(CloseDay::class)->execute($this->day, null),
        );

        $this->assertSame(["Operating day #{$this->day->id} is not open."], $results);
        $this->assertSame(0, Ticket::count());
    }

    public function test_closed_day_counts_a_ticket_recorded_meanwhile(): void
    {
        $results = $this->runWhileLocked($this->day, <<<'PHP'
app(App\Domains\Register\Actions\Days\CloseDay::class)->execute(App\Domains\Register\Models\OperatingDay::findOrFail((int) $argv[1]), null);
PHP, [[(string) $this->day->id]], fn () => app(CreateTicket::class)->execute($this->day, $this->ticketData()));

        $this->assertSame(['ok'], $results);
        $this->assertSame([500, 500], [$this->day->refresh()->total_cash_cents, $this->day->closing_balance_cents]);
    }

    public function test_voucher_is_used_by_only_one_of_two_simultaneous_tickets(): void
    {
        $voucher = Voucher::factory()->create([
            'product_id' => $this->product->id, 'season_id' => $this->day->season_id, 'member_id' => Member::factory()->create()->id, 'discount_percent' => 100,
        ]);
        $sale = [(string) $this->day->id, json_encode($this->ticketData(['voucher_ids' => [$voucher->id]]))];

        $results = $this->runWhileLocked($this->day, self::SELL, [$sale, $sale]);

        $this->assertSame(['Ce bon a déjà été utilisé.', 'ok'], $results);
        $this->assertSame([1, 1], [Ticket::count(), TicketItem::where('voucher_id', $voucher->id)->count()]);
    }

    public function test_ticket_is_refunded_only_once(): void
    {
        $ticket = app(CreateTicket::class)->execute($this->day, $this->ticketData());
        $worker = [(string) $ticket->id];

        $results = $this->runWhileLocked($ticket, <<<'PHP'
app(App\Domains\Register\Actions\Tickets\RefundTicket::class)->execute(App\Domains\Register\Models\Ticket::findOrFail((int) $argv[1]));
PHP, [$worker, $worker]);

        $this->assertSame(["Ticket #{$ticket->id} is already refunded.", 'ok'], $results);
        $this->assertSame(20, app(StockLevels::class)->forProduct($this->product, $this->location));
        $this->assertSame(0, $this->day->refresh()->total_cash_cents);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function ticketData(array $item = []): array
    {
        return [
            'payment_method' => 'cash',
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => $this->location->id,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1] + $item],
        ];
    }
}
