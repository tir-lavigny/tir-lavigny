<?php

namespace Tests\Feature\API\Register;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Tickets\CreateTicket;
use App\Domains\Register\Exceptions\VoucherAlreadyUsed;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Ticket;
use App\Domains\Register\Models\TicketItem;
use App\Domains\Register\Models\Voucher;
use App\Domains\Stock\Models\StockLocation;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Feature\API\AuthTestHelper;
use Tests\TestCase;

class TicketControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private array $tokens;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->user = User::factory()->create();
        $this->user->assignRole('cashier');
        $this->tokens = AuthTestHelper::generateTokens($this->user);
    }

    protected function tearDown(): void
    {
        AuthTestHelper::clearUser($this->user);
        parent::tearDown();
    }

    private function authHeaders(): array
    {
        return [
            'Authorization' => 'Bearer '.$this->tokens['accessToken'],
            'Idempotency-Key' => (string) Str::uuid(),
        ];
    }

    // --- store() ---

    public function test_store_is_refused_when_the_voucher_was_used_meanwhile(): void
    {
        $this->mock(CreateTicket::class)->shouldReceive('execute')->andThrow(VoucherAlreadyUsed::cannotUseAgain());

        $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => OperatingDay::factory()->create()->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [['product_id' => Product::factory()->create(['allows_custom_price' => false])->id, 'quantity' => 1]],
        ], $this->authHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'The voucher has already been used.');
    }

    public function test_store_refuses_an_inactive_stock_location(): void
    {
        $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => OperatingDay::factory()->create(['date' => Carbon::today('Europe/Zurich')->toDateString()])->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->inactive()->create()->id,
            'items' => [['product_id' => Product::factory()->create(['allows_custom_price' => false])->id, 'quantity' => 1]],
        ], $this->authHeaders())
            ->assertUnprocessable()
            ->assertOnlyJsonValidationErrors(['stock_location_id' => 'Cet emplacement n\'existe pas ou est désactivé. Choisissez-en un autre.']);

        $this->assertDatabaseEmpty('tickets');
    }

    public function test_store_creates_ticket_with_items(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 5.00,
        ]);

        $response = $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ], $this->authHeaders());

        $response->assertCreated();
        $response->assertJsonPath('data.payment_method', 'cash');
        $this->assertDatabaseHas('tickets', [
            'operating_day_id' => $day->id,
            'total_cents' => 1000,
        ]);
    }

    public function test_store_computes_subtotal_correctly(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 3.50,
        ]);

        $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'twint',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ], $this->authHeaders())->assertCreated();

        $this->assertDatabaseHas('ticket_items', [
            'product_id' => $product->id,
            'quantity' => 3,
            'unit_price_cents' => 350,
            'subtotal_cents' => 1050,
        ]);
    }

    public function test_store_with_multiple_items(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product1 = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 5.00,
        ]);
        $product2 = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 3.00,
        ]);

        $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product1->id, 'quantity' => 2],
                ['product_id' => $product2->id, 'quantity' => 1],
            ],
        ], $this->authHeaders())->assertCreated();

        $this->assertDatabaseHas('tickets', ['total_cents' => 1300]);
        $this->assertDatabaseCount('ticket_items', 2);
    }

    public function test_store_applies_voucher_discount(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->subMonth(),
            'end_date' => Carbon::now()->addMonth(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 10.00,
        ]);
        $voucher = Voucher::factory()->percent()->create([
            'discount_percent' => 10.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
        ]);

        $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'member_id' => $voucher->member_id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'voucher_ids' => [$voucher->id]],
            ],
        ], $this->authHeaders())->assertCreated();

        $this->assertDatabaseHas('ticket_items', [
            'product_id' => $product->id,
            'voucher_id' => $voucher->id,
            'subtotal_cents' => 900,
        ]);
    }

    public function test_store_applies_multiple_vouchers_to_one_line(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->subMonth(),
            'end_date' => Carbon::now()->addMonth(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 10.00,
        ]);
        $member = Member::factory()->create();
        $voucher1 = Voucher::factory()->percent()->create([
            'discount_percent' => 100.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
            'member_id' => $member->id,
        ]);
        $voucher2 = Voucher::factory()->percent()->create([
            'discount_percent' => 100.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
            'member_id' => $member->id,
        ]);

        $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'member_id' => $member->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3, 'voucher_ids' => [$voucher1->id, $voucher2->id]],
            ],
        ], $this->authHeaders())->assertCreated();

        $this->assertDatabaseHas('tickets', ['total_cents' => 1000]);
        $this->assertDatabaseCount('ticket_items', 3);
        $this->assertDatabaseHas('ticket_items', [
            'product_id' => $product->id,
            'voucher_id' => $voucher1->id,
            'quantity' => 1,
            'subtotal_cents' => 0,
        ]);
        $this->assertDatabaseHas('ticket_items', [
            'product_id' => $product->id,
            'voucher_id' => $voucher2->id,
            'quantity' => 1,
            'subtotal_cents' => 0,
        ]);
        $this->assertDatabaseHas('ticket_items', [
            'product_id' => $product->id,
            'voucher_id' => null,
            'quantity' => 1,
            'subtotal_cents' => 1000,
        ]);
    }

    public function test_store_rejects_more_vouchers_than_quantity(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->subMonth(),
            'end_date' => Carbon::now()->addMonth(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 10.00,
        ]);
        $member = Member::factory()->create();
        $voucher1 = Voucher::factory()->percent()->create([
            'discount_percent' => 100.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
            'member_id' => $member->id,
        ]);
        $voucher2 = Voucher::factory()->percent()->create([
            'discount_percent' => 100.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
            'member_id' => $member->id,
        ]);

        $response = $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'member_id' => $member->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'voucher_ids' => [$voucher1->id, $voucher2->id]],
            ],
        ], $this->authHeaders());

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['items.0.voucher_ids']);
    }

    public function test_store_rejects_duplicate_voucher_within_ticket(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->subMonth(),
            'end_date' => Carbon::now()->addMonth(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 10.00,
        ]);
        $voucher = Voucher::factory()->percent()->create([
            'discount_percent' => 100.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
        ]);

        $response = $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'member_id' => $voucher->member_id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'voucher_ids' => [$voucher->id]],
                ['product_id' => $product->id, 'quantity' => 1, 'voucher_ids' => [$voucher->id]],
            ],
        ], $this->authHeaders());

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['items.1.voucher_ids']);
    }

    public function test_store_with_custom_unit_price(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->allowsCustomPrice()->create([
            'category_id' => $category->id,
            'unit_price' => 10.00,
        ]);

        $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'custom_unit_price' => 7.50],
            ],
        ], $this->authHeaders())->assertCreated();

        $this->assertDatabaseHas('ticket_items', [
            'product_id' => $product->id,
            'unit_price_cents' => 750,
            'subtotal_cents' => 750,
        ]);
    }

    public function test_store_recalculates_day_totals(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
            'total_cash' => 0,
            'total_twint' => 0,
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 25.00,
        ]);

        $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ], $this->authHeaders())->assertCreated();

        $this->assertEquals('25.00', $day->fresh()->total_cash);
    }

    public function test_store_fails_for_closed_operating_day(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->closed()->create([
            'season_id' => $season->id,
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create(['category_id' => $category->id]);

        $response = $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ], $this->authHeaders());

        $response->assertUnprocessable();
    }

    public function test_store_fails_with_empty_items(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
        ]);

        $response = $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [],
        ], $this->authHeaders());

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['items']);
    }

    public function test_store_fails_with_invalid_payment_method(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create(['category_id' => $category->id]);

        $response = $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'credit',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ], $this->authHeaders());

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['payment_method']);
    }

    public function test_store_requires_authentication(): void
    {
        $response = $this->postJson(route('api.register.tickets.store'), [
            'payment_method' => 'cash',
            'operating_day_id' => 1,
            'stock_location_id' => StockLocation::factory()->create()->id,
            'items' => [['product_id' => 1, 'quantity' => 1]],
        ]);

        $response->assertUnauthorized();
    }

    // --- show() ---

    public function test_show_returns_ticket_with_items(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create(['season_id' => $season->id]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create(['category_id' => $category->id]);
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 5.00,
        ]);
        TicketItem::factory()->create([
            'ticket_id' => $ticket->id,
            'product_id' => $product->id,
        ]);

        $response = $this->getJson(route('api.register.tickets.show', $ticket), $this->authHeaders());

        $response->assertOk();
        $response->assertJsonPath('data.id', $ticket->id);
        $response->assertJsonCount(1, 'data.ticketItems');
    }

    public function test_show_returns_the_member_and_the_stock_location(): void
    {
        $member = Member::factory()->create(['first_name' => 'Anna', 'last_name' => 'Exemple']);
        $location = StockLocation::factory()->create(['name' => 'Bar']);
        $ticket = Ticket::factory()->create(['member_id' => $member->id, 'stock_location_id' => $location->id]);

        $this->getJson(route('api.register.tickets.show', $ticket), $this->authHeaders())
            ->assertOk()
            ->assertJsonPath('data.member', ['id' => $member->id, 'first_name' => 'Anna', 'last_name' => 'Exemple'])
            ->assertJsonPath('data.stockLocation.name', 'Bar');
    }

    public function test_show_returns_a_refunded_ticket_with_its_items(): void
    {
        $ticket = Ticket::factory()->create();
        $item = TicketItem::factory()->create(['ticket_id' => $ticket->id]);
        $ticket->delete();

        $this->getJson(route('api.register.tickets.show', $ticket), $this->authHeaders())
            ->assertOk()
            ->assertJsonPath('data.member', null)
            ->assertJsonPath('data.ticketItems.0.id', $item->id);
    }

    public function test_show_returns_404_for_nonexistent_ticket(): void
    {
        $response = $this->getJson(route('api.register.tickets.show', 9999), $this->authHeaders());

        $response->assertNotFound();
    }

    // --- preview() ---

    public function test_preview_returns_total_without_writing_to_db(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 5.00,
        ]);

        $response = $this->postJson(route('api.register.tickets.preview'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
        ], $this->authHeaders());

        $response->assertOk();
        $response->json('total', 10.00);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertDatabaseCount('ticket_items', 0);
    }

    public function test_preview_computes_voucher_discount(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->subMonth(),
            'end_date' => Carbon::now()->addMonth(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 10.00,
        ]);
        $voucher = Voucher::factory()->percent()->create([
            'discount_percent' => 10.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
        ]);

        $response = $this->postJson(route('api.register.tickets.preview'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'member_id' => $voucher->member_id,
            'sold_at' => now()->toDateTimeString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'voucher_ids' => [$voucher->id]],
            ],
        ], $this->authHeaders());

        $response->assertOk();
        $response->json('items.0.subtotal', 9.00);
    }

    public function test_preview_expands_voucher_rows_per_unit(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 10.00,
        ]);
        $member = Member::factory()->create();
        $voucher1 = Voucher::factory()->percent()->create([
            'discount_percent' => 100.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
            'member_id' => $member->id,
        ]);
        $voucher2 = Voucher::factory()->percent()->create([
            'discount_percent' => 100.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
            'member_id' => $member->id,
        ]);

        $response = $this->postJson(route('api.register.tickets.preview'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'member_id' => $member->id,
            'sold_at' => now()->toDateTimeString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3, 'voucher_ids' => [$voucher1->id, $voucher2->id]],
            ],
        ], $this->authHeaders());

        $response->assertOk();
        $this->assertEquals(10.00, $response->json('total'));
        $this->assertCount(3, $response->json('items'));
        $this->assertEquals($voucher1->id, $response->json('items.0.voucher_id'));
        $this->assertEquals(1, $response->json('items.0.quantity'));
        $this->assertEquals(0.00, $response->json('items.0.subtotal'));
        $this->assertEquals($voucher2->id, $response->json('items.1.voucher_id'));
        $this->assertNull($response->json('items.2.voucher_id'));
        $this->assertEquals(1, $response->json('items.2.quantity'));
        $this->assertEquals(10.00, $response->json('items.2.subtotal'));
    }

    public function test_preview_fails_for_closed_operating_day(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->closed()->create([
            'season_id' => $season->id,
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create(['category_id' => $category->id]);

        $response = $this->postJson(route('api.register.tickets.preview'), [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'sold_at' => now()->toDateTimeString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
        ], $this->authHeaders());

        $response->assertUnprocessable();
    }

    public function test_preview_requires_authentication(): void
    {
        $response = $this->postJson(route('api.register.tickets.preview'), [
            'payment_method' => 'cash',
            'operating_day_id' => 1,
            'items' => [['product_id' => 1, 'quantity' => 1]],
        ]);

        $response->assertUnauthorized();
    }

    public function test_preview_matches_store_computation(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'unit_price' => 7.50,
        ]);
        $voucher = Voucher::factory()->fixed()->create([
            'discount_fixed' => 2.00,
            'product_id' => $product->id,
            'season_id' => $season->id,
        ]);

        $payload = [
            'payment_method' => 'cash',
            'operating_day_id' => $day->id,
            'member_id' => $voucher->member_id,
            'sold_at' => now()->toDateTimeString(),
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3, 'voucher_ids' => [$voucher->id]],
            ],
        ];

        $previewResponse = $this->postJson(route('api.register.tickets.preview'), $payload, $this->authHeaders());
        $storeResponse = $this->postJson(route('api.register.tickets.store'), array_merge($payload, ['stock_location_id' => StockLocation::factory()->create()->id]), $this->authHeaders());

        $previewResponse->assertOk();
        $storeResponse->assertCreated();

        $previewTotal = $previewResponse->json('total');
        $storeTotal = $storeResponse->json('data.total');

        $this->assertEquals($storeTotal, $previewTotal);
    }

    // --- refund() ---

    public function test_refund_soft_deletes_ticket(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create(['category_id' => $category->id]);
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 5.00,
        ]);
        TicketItem::factory()->create([
            'ticket_id' => $ticket->id,
            'product_id' => $product->id,
        ]);

        $response = $this->postJson(route('api.register.tickets.refund', $ticket), [], $this->authHeaders());

        $response->assertOk();
        $this->assertSoftDeleted('tickets', ['id' => $ticket->id]);
    }

    public function test_refund_recalculates_day_totals(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
            'total_cash' => 5.00,
            'total_twint' => 0,
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create(['category_id' => $category->id]);
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 5.00,
        ]);
        TicketItem::factory()->create([
            'ticket_id' => $ticket->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 5.00,
            'subtotal' => 5.00,
        ]);

        $this->postJson(route('api.register.tickets.refund', $ticket), [], $this->authHeaders())->assertOk();

        $this->assertEquals('0.00', $day->fresh()->total_cash);
    }

    public function test_refund_fails_for_closed_operating_day(): void
    {
        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->closed()->create([
            'season_id' => $season->id,
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create(['category_id' => $category->id]);
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 5.00,
        ]);

        $response = $this->postJson(route('api.register.tickets.refund', $ticket), [], $this->authHeaders());

        $response->assertUnprocessable();
        $this->assertDatabaseHas('tickets', ['id' => $ticket->id, 'deleted_at' => null]);
    }

    public function test_refund_requires_permission(): void
    {
        $this->user->syncRoles('accountant');

        $season = Season::factory()->create([
            'start_date' => Carbon::now()->startOfYear(),
            'end_date' => Carbon::now()->endOfYear(),
        ]);
        $day = OperatingDay::factory()->create([
            'season_id' => $season->id,
            'closed_at' => null,
            'date' => Carbon::today('Europe/Zurich')->toDateString(),
        ]);
        $category = Category::factory()->create(['is_restricted' => false]);
        $product = Product::factory()->create(['category_id' => $category->id]);
        $ticket = Ticket::factory()->cash()->create([
            'operating_day_id' => $day->id,
            'total' => 5.00,
        ]);

        $response = $this->postJson(route('api.register.tickets.refund', $ticket), [], $this->authHeaders());

        $response->assertForbidden();
    }
}
