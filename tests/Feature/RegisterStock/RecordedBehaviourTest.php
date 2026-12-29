<?php

namespace Tests\Feature\RegisterStock;

use App\Domains\Register\Models\Season;
use App\Http\Controllers\BackOffice\Register\ReportExportController;
use App\Models\Member;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\RecordsBehaviour;
use Tests\TestCase;

/**
 * Plays two days at the club through the real routes and compares every response, stored row, log and email with the
 * recordings in tests/Fixtures/RegisterStock. It protects the refactoring of Register and Stock: see RecordsBehaviour.
 */
class RecordedBehaviourTest extends TestCase
{
    use RecordsBehaviour, RefreshDatabase;

    private const TABLES = [
        'activity_logs', 'cash_movements', 'categories', 'operating_days', 'price_list_items', 'price_lists',
        'product_product', 'products', 'seasons', 'stock_archived_movements', 'stock_count_lines', 'stock_counts',
        'stock_locations', 'stock_movements', 'stock_snapshot_lines', 'stock_snapshots', 'stock_transfer_lines',
        'stock_transfers', 'ticket_items', 'tickets', 'vouchers',
    ];

    private const BEER = 1;

    private const SYRUP = 2;

    private const THURSDAY = 3;

    private const OPENING = 4;

    private const CHALLENGE = 5;

    private const CORRECTION = 6;

    private const DONATION = 7;

    private const PACK = 8;

    private const LICENCE = 9;

    private const OLD_PRODUCT = 10;

    private const BAR = 1;

    private const CELLAR = 2;

    private User $admin;

    private User $cashier;

    /** @var array<int, array<string, mixed>> */
    private array $steps = [];

    /** Ids are part of the recordings, and MariaDB does not reset them when a transaction is rolled back. */
    protected function beforeRefreshingDatabase(): void
    {
        if (config('database.default') !== 'sqlite') {
            RefreshDatabaseState::$migrated = false;
        }
    }

    public function test_two_days_at_the_club_match_the_recordings(): void
    {
        config(['app.debug' => false]);
        $this->travelTo(Carbon::parse('2026-06-14 09:00:00', 'Europe/Zurich'));
        $this->createPeople();
        $this->startRecording();

        $this->prepareCatalog();
        $this->prepareSeasonAndVouchers();
        $this->prepareStock();
        $this->assertStepsMatch('writes/1-preparation');

        $this->playFirstDay();
        $this->assertStepsMatch('writes/2-first-day');

        $this->travelTo(Carbon::parse('2026-06-15 13:00:00', 'Europe/Zurich'));
        $this->playSecondDay();
        $this->assertStepsMatch('writes/3-second-day');

        $this->manageStock();
        $this->assertStepsMatch('writes/4-stock');

        $this->manageOffice();
        $this->assertStepsMatch('writes/5-office');

        $this->assertReadsMatch();
        $this->assertEveryRouteWasRecorded();
    }

    private function createPeople(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Admin', 'email' => 'admin@example.test']);
        $this->admin->assignRole('admin');
        $this->cashier = User::factory()->create(['name' => 'Caisse', 'email' => 'caisse@example.test']);
        $this->cashier->assignRole('cashier');
        User::factory()->create(['name' => 'Remarques', 'email' => 'remarques@example.test'])
            ->assignRole('get register close operating day remark');

        foreach ([['Anna', 'Exemple', 'active'], ['Bruno', 'Modèle', 'active'], ['Carla', 'Essai', 'passive']] as [$firstName, $lastName, $status]) {
            Member::factory()->create([
                'first_name' => $firstName, 'last_name' => $lastName, 'status' => $status, 'street' => 'Rue du Test 1',
                'email' => Str::lower($firstName).'@example.test', 'tel' => '021 000 00 00', 'npa' => '1175', 'city' => 'Lavigny',
            ]);
        }
    }

    private function prepareCatalog(): void
    {
        $this->office('POST', 'bo.register.categories.store', [], ['name' => 'Boissons', 'is_restricted' => false]);
        $this->office('POST', 'bo.register.categories.store', [], ['name' => 'Réservé', 'is_restricted' => true]);
        $this->office('POST', 'bo.register.categories.store', [], ['name' => 'Tir']);
        $this->office('POST', 'bo.register.categories.store', [], ['name' => 'Vieux articles']);
        $this->office('POST', 'bo.register.categories.store', [], ['name' => 'Boissons']);
        $this->office('PUT', 'bo.register.categories.update', [3], ['name' => 'Tirs']);

        foreach ([
            ['Bière', 3.5, 1, true, false], ['Sirop', 2, 1, true, false], ['Tir du jeudi', 20, 3, false, false],
            ['Ouverture', 15, 3, false, false], ['Challenge "La Gouille"', 25, 3, false, false],
            ['Correction', 0, 2, false, true], ['Don', 0, 1, false, true], ['Pack apéro', 9.9, 1, false, false],
            ['Licence', 80, 2, false, false], ['Ancien produit', 1, 1, false, false], ['Produit retiré', 1, 4, false, false],
        ] as [$name, $price, $category, $stockable, $custom]) {
            $this->office('POST', 'bo.register.products.store', [], [
                'name' => $name, 'unit_price' => $price, 'category_id' => $category, 'is_stockable' => $stockable, 'allows_custom_price' => $custom,
            ]);
        }

        $this->office('PUT', 'bo.register.products.update', [self::SYRUP], ['name' => 'Sirop', 'unit_price' => 2.5]);
        $this->office('POST', 'bo.register.products.attach-child', [self::PACK], ['child_product_id' => self::BEER, 'quantity' => 2]);
        $this->office('POST', 'bo.register.products.attach-child', [self::PACK], ['child_product_id' => self::SYRUP, 'quantity' => 1]);
        $this->office('POST', 'bo.register.products.attach-child', [self::PACK], ['child_product_id' => self::LICENCE, 'quantity' => 1]);
        $this->office('DELETE', 'bo.register.products.detach-child', [self::PACK, self::LICENCE]);
        $this->office('DELETE', 'bo.register.products.destroy', [self::OLD_PRODUCT]);
        $this->office('DELETE', 'bo.register.categories.destroy', [4]);

        $items = [['product_id' => self::BEER, 'unit_price' => 3], ['product_id' => self::SYRUP, 'unit_price' => 2]];
        $this->office('POST', 'bo.register.price-lists.store', [], ['name' => 'Tarif membres', 'notes' => 'Été', 'items' => $items]);
        $this->office('POST', 'bo.register.price-lists.duplicate', [1]);
        $this->office('PUT', 'bo.register.price-lists.update', [2], ['name' => 'Tarif normal', 'notes' => null, 'items' => [['product_id' => self::BEER, 'unit_price' => 3.5]]]);
        $this->office('POST', 'bo.register.price-lists.sync-from-catalog', [2]);
        $this->office('POST', 'bo.register.price-lists.apply', [1]);
        $this->office('POST', 'bo.register.price-lists.sync-prices', [2]);
        $this->office('POST', 'bo.register.price-lists.duplicate', [1]);
        $this->office('DELETE', 'bo.register.price-lists.destroy', [3]);
    }

    private function prepareSeasonAndVouchers(): void
    {
        $this->office('POST', 'bo.register.seasons.store', [], ['name' => 'Saison 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'initial_balance' => 100]);
        $this->office('POST', 'bo.register.seasons.store', [], ['name' => 'Saison 2027', 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'initial_balance' => 0]);
        $this->office('POST', 'bo.register.seasons.store', [], ['name' => 'Invalide', 'start_date' => '2027-01-01', 'end_date' => '2026-12-31', 'initial_balance' => 0]);
        $this->office('POST', 'bo.register.seasons.generate-base-vouchers', [1]);
        $this->office('POST', 'bo.register.seasons.generate-base-vouchers', [1]);

        $voucher = ['product_id' => self::BEER, 'season_id' => 1, 'member_id' => 1];
        $this->office('POST', 'bo.register.vouchers.store', [], ['discount_fixed' => 1.2] + $voucher);
        $this->office('POST', 'bo.register.vouchers.store', [], ['discount_percent' => 50] + $voucher);
        $this->office('POST', 'bo.register.vouchers.store', [], ['discount_percent' => 10] + $voucher);
        $this->office('POST', 'bo.register.vouchers.store', [], ['discount_percent' => 20] + $voucher);
        $this->office('POST', 'bo.register.vouchers.store', [], $voucher);
        $this->office('PUT', 'bo.register.vouchers.update', [13], ['discount_percent' => 15]);
        $this->office('DELETE', 'bo.register.vouchers.destroy', [14]);
    }

    private function prepareStock(): void
    {
        $this->office('POST', 'bo.stock.locations.store', [], ['name' => 'Buvette', 'description' => 'Rez', 'active' => true]);
        $this->office('POST', 'bo.stock.locations.store', [], ['name' => 'Cave', 'description' => null, 'active' => true]);
        $this->office('POST', 'bo.stock.locations.store', [], ['name' => 'Ancien', 'active' => true]);
        $this->office('PUT', 'bo.stock.locations.update', [3], ['name' => 'Ancien local', 'description' => 'Fermé', 'active' => false]);

        foreach ([[self::BAR, 24, 12], [self::CELLAR, 60, 30]] as $index => [$location, $beers, $syrups]) {
            $this->office('POST', 'bo.stock.counts.store', [], ['stock_location_id' => $location, 'type' => 'initial']);
            $this->office('POST', 'bo.stock.counts.complete', [$index + 1], ['lines' => [
                ['product_id' => self::BEER, 'counted_quantity' => $beers], ['product_id' => self::SYRUP, 'counted_quantity' => $syrups],
            ]]);
        }
    }

    private function playFirstDay(): void
    {
        $this->pos('GET', 'api.register.operating-days.current');
        $this->office('POST', 'bo.register.operating-days.store', [], ['season_id' => 1, 'date' => '2026-06-15']);
        $this->office('POST', 'bo.register.operating-days.store', [], ['season_id' => 1, 'date' => '2026-06-14']);
        $this->office('POST', 'bo.register.operating-days.store', [], ['season_id' => 1, 'date' => '2026-06-14']);
        $this->sell(1, 'cash', [['product_id' => self::BEER, 'quantity' => 2], ['product_id' => self::SYRUP, 'quantity' => 1]]);
        $this->sell(1, 'twint', [['product_id' => self::THURSDAY, 'quantity' => 1, 'voucher_ids' => [1]]], member: 1);
        $this->office('POST', 'bo.register.seasons.cash-movements.store', [1], ['direction' => 'in', 'amount' => 50, 'occurred_at' => '2026-06-14', 'remark' => 'Fond de caisse']);
        $this->office('POST', 'bo.register.seasons.cash-movements.store', [1], ['direction' => 'out', 'amount' => 20.35, 'occurred_at' => '2026-06-13']);
        $this->office('POST', 'bo.register.seasons.cash-movements.store', [1], ['direction' => 'in', 'amount' => 0, 'occurred_at' => '2026-06-20']);
        $this->office('PUT', 'bo.register.operating-days.update', [1], ['cash_remark' => 'Rien à signaler']);
        $this->office('PUT', 'bo.register.operating-days.update', [1], ['status' => 'closed']);
        $this->office('PUT', 'bo.register.operating-days.update', [1], ['status' => 'closed']);
    }

    private function playSecondDay(): void
    {
        $this->office('PUT', 'bo.register.operating-days.update', [1], ['status' => 'open']);
        $this->pos('GET', 'api.register.operating-days.previous-unclosed');
        $this->sell(1, 'cash', [['product_id' => self::BEER, 'quantity' => 1]]);
        $this->office('PUT', 'bo.register.operating-days.update', [1], ['status' => 'closed']);
        $this->pos('GET', 'api.register.operating-days.current');
        $this->pos('GET', 'api.register.members.vouchers', [1]);
        $this->pos('GET', 'api.register.members.vouchers', [3]);
        $this->pos('POST', 'api.register.operating-days.store', [], ['season_id' => 1]);
        $this->pos('POST', 'api.register.operating-days.store', [], ['season_id' => 1]);

        $everything = [
            ['product_id' => self::BEER, 'quantity' => 3, 'voucher_ids' => [11, 12]],
            ['product_id' => self::PACK, 'quantity' => 2],
            ['product_id' => self::DONATION, 'quantity' => 1, 'custom_unit_price' => 7.35],
        ];
        $this->pos('POST', 'api.register.tickets.preview', [], ['operating_day_id' => 2, 'sold_at' => now()->toIso8601String(), 'items' => $everything]);
        $this->sell(2, 'cash', $everything, member: 1);
        $this->sell(2, 'twint', [['product_id' => self::BEER, 'quantity' => 1]], location: self::CELLAR);
        $this->sell(2, 'cash', [['product_id' => self::SYRUP, 'quantity' => 4]]);
        $this->sell(2, 'cash', [['product_id' => self::BEER, 'quantity' => 1, 'voucher_ids' => [11]]], member: 1);
        $this->sell(2, 'cash', [['product_id' => self::THURSDAY, 'quantity' => 1, 'voucher_ids' => [6]]], member: 1);
        $this->sell(1, 'cash', [['product_id' => self::BEER, 'quantity' => 1]]);
        $this->sell(2, 'cheque', []);
        $this->pos('POST', 'api.register.tickets.refund', [5]);
        $this->pos('POST', 'api.register.tickets.refund', [1]);
        $this->office('POST', 'bo.register.tickets.refund', [4]);

        $loss = ['operating_day_id' => 2, 'stock_location_id' => self::BAR, 'product_id' => self::BEER, 'quantity' => 1, 'reason' => 'Bouteille cassée'];
        $this->pos('POST', 'api.stock.losses.store', [], $loss);
        $this->pos('POST', 'api.stock.losses.store', [], ['operating_day_id' => 1] + $loss);
        $this->pos('POST', 'api.stock.losses.store', [], ['operating_day_id' => 2]);

        $this->office('POST', 'bo.register.operating-days.corrections.store', [1], ['amount' => -4.5]);
        $this->office('POST', 'bo.register.operating-days.corrections.store', [1], ['amount' => 0]);
        $this->pos('PATCH', 'api.register.operating-days.update', [2], ['status' => 'closed', 'cash_remark' => 'Il manque 2 francs.']);
        $this->pos('PATCH', 'api.register.operating-days.update', [2], ['status' => 'closed']);
        $this->sell(2, 'cash', [['product_id' => self::BEER, 'quantity' => 1]]);
        $this->pos('GET', 'api.stock.losses.index', [self::BAR, 2]);
        $this->office('PUT', 'bo.register.operating-days.update', [2], ['status' => 'open']);
        $this->pos('PATCH', 'api.register.operating-days.update', [2], ['status' => 'closed']);
        $this->pos('PATCH', 'api.register.operating-days.update', [2], ['status' => 'open']);
        $this->pos('PATCH', 'api.register.operating-days.update', [2], ['status' => 'open'], $this->admin);
        $this->pos('PATCH', 'api.register.operating-days.update', [2], ['cash_remark' => 'Compté deux fois']);
    }

    private function manageStock(): void
    {
        $this->office('POST', 'bo.stock.transfers.store', [self::CELLAR], ['to_location_id' => self::BAR, 'reason' => 'Réassort', 'items' => [
            ['product_id' => self::BEER, 'quantity' => 10], ['product_id' => self::SYRUP, 'quantity' => 5],
        ]]);
        $this->office('POST', 'bo.stock.transfers.store', [self::CELLAR], ['to_location_id' => self::BAR, 'items' => [['product_id' => self::BEER, 'quantity' => 500]]]);
        $this->office('POST', 'bo.stock.losses.store', [self::CELLAR], ['product_id' => self::SYRUP, 'quantity' => 2, 'reason' => 'Périmé']);
        $this->office('POST', 'bo.stock.locations.compact', [self::CELLAR]);
        $this->sell(2, 'cash', [['product_id' => self::BEER, 'quantity' => 2]], location: self::CELLAR);
        $this->office('POST', 'bo.stock.counts.store', [], ['stock_location_id' => self::BAR, 'type' => 'adjustment']);
        $this->office('POST', 'bo.stock.counts.complete', [3], ['lines' => [
            ['product_id' => self::BEER, 'counted_quantity' => 20], ['product_id' => self::SYRUP, 'counted_quantity' => 14],
        ]]);
        $this->office('POST', 'bo.stock.counts.store', [], ['stock_location_id' => self::CELLAR, 'type' => 'final']);
    }

    private function manageOffice(): void
    {
        $this->office('PUT', 'bo.register.seasons.cash-movements.update', [1, 2], ['direction' => 'out', 'amount' => 10, 'occurred_at' => '2026-06-15', 'remark' => 'Achat']);
        $this->office('POST', 'bo.register.seasons.cash-movements.store', [1], ['direction' => 'in', 'amount' => 5, 'occurred_at' => '2026-06-15']);
        $this->office('DELETE', 'bo.register.seasons.cash-movements.destroy', [1, 3]);
        $this->office('PUT', 'bo.register.seasons.update', [1], ['name' => 'Saison 2026', 'initial_balance' => 120.5]);
        $this->office('DELETE', 'bo.register.seasons.destroy', [1]);
        $this->office('DELETE', 'bo.register.seasons.destroy', [2]);
        $this->office('DELETE', 'bo.register.vouchers.destroy', [1]);
        $this->office('PUT', 'bo.register.vouchers.update', [1], ['discount_percent' => 1]);
        $this->office('DELETE', 'bo.register.products.destroy', [self::DONATION]);

        $this->office('POST', 'bo.register.trash.restore', ['voucher', 14]);
        $this->office('POST', 'bo.register.trash.restore', ['voucher', 14], ['confirm' => true]);
        $this->office('POST', 'bo.register.trash.restore', ['ticket', 5]);
        $this->office('POST', 'bo.register.trash.restore', ['season', 2]);
        $this->office('DELETE', 'bo.register.trash.force-delete', ['category', 4]);
        $this->office('POST', 'bo.register.trash.restore', ['category', 4], ['confirm' => true]);
        $this->office('DELETE', 'bo.register.trash.force-delete', ['product', self::OLD_PRODUCT]);
        $this->office('DELETE', 'bo.register.trash.force-delete', ['ticket', 5]);
        $this->office('DELETE', 'bo.register.vouchers.destroy', [14]);
    }

    private function assertReadsMatch(): void
    {
        $reads = [];

        foreach ([
            'api.register.categories.index' => [[]], 'api.register.operating-days.current' => [[]],
            'api.register.operating-days.previous-unclosed' => [[]], 'api.register.operating-days.show' => [[1], [2]],
            'api.register.members.index' => [[]], 'api.register.members.vouchers' => [[1]],
            'api.register.products.index' => [[]], 'api.register.products.show' => [[self::PACK]],
            'api.register.seasons.current' => [[]], 'api.register.tickets.show' => [[3], [5]],
            'api.stock.locations.index' => [[]], 'api.stock.losses.index' => [[self::BAR, 2], [self::CELLAR, 2]],
        ] as $name => $parameterSets) {
            foreach ($parameterSets as $parameters) {
                foreach (['caisse' => $this->cashier, 'admin' => $this->admin] as $role => $user) {
                    $reads['api'][$this->label($name, $parameters)." ({$role})"] = $this->describeResponse($this->sendToApi('GET', $name, $parameters, [], $user));
                }
            }
        }

        foreach ([
            'catalog' => [
                'bo.register.categories.index' => [[]], 'bo.register.categories.create' => [[]], 'bo.register.categories.edit' => [[1]],
                'bo.register.products.index' => [[], ['search' => 'biere']], 'bo.register.products.create' => [[]],
                'bo.register.products.show' => [[self::PACK]], 'bo.register.products.edit' => [[self::BEER]],
                'bo.register.price-lists.index' => [[]], 'bo.register.price-lists.create' => [[]], 'bo.register.price-lists.edit' => [[1]],
                'bo.register.price-lists.apply.preview' => [[2]], 'bo.register.price-lists.preview' => [[2]],
            ],
            'register' => [
                'bo.register.operating-days.index' => [[], ['season_id' => 2]], 'bo.register.operating-days.create' => [[]],
                'bo.register.operating-days.show' => [[1], [2]], 'bo.register.seasons.index' => [[]], 'bo.register.seasons.create' => [[]],
                'bo.register.seasons.show' => [[1]], 'bo.register.seasons.edit' => [[1]], 'bo.register.seasons.preview-base-vouchers' => [[1]],
                'bo.register.tickets.show' => [[3], [5]], 'bo.register.trash.index' => [[], ['member_id' => 1]],
                'bo.register.vouchers.index' => [[]], 'bo.register.vouchers.create' => [[]], 'bo.register.vouchers.edit' => [[13]],
            ],
            'reports' => [
                'bo.register.reports.index' => [[]], 'bo.register.reports.day-detail' => [[2]], 'bo.register.reports.day-summary' => [[2]],
                'bo.register.reports.period' => [[], ['from' => '2026-06-15', 'to' => '2026-06-16', 'detail' => 'items']],
                'bo.register.reports.season' => [[1], [1, 'detail' => 'tickets'], [1, 'detail' => 'items'], [1, 'detail' => 'stock'], [1, 'detail' => 'stock-movements']],
                'dashboard' => [[]],
            ],
            'stock' => [
                'bo.stock.locations.index' => [[]], 'bo.stock.locations.create' => [[]], 'bo.stock.locations.show' => [[self::BAR], [self::CELLAR]],
                'bo.stock.locations.edit' => [[3]], 'bo.stock.counts.index' => [[]], 'bo.stock.counts.create' => [[]], 'bo.stock.counts.show' => [[3], [4]],
                'bo.stock.losses.index' => [[]], 'bo.stock.losses.create' => [[]], 'bo.stock.losses.show' => [[$this->lastLossId()]],
                'bo.stock.transfers.index' => [[]], 'bo.stock.transfers.create' => [[]], 'bo.stock.transfers.show' => [[1]],
            ],
        ] as $section => $pages) {
            foreach ($pages as $name => $parameterSets) {
                foreach ($parameterSets as $parameters) {
                    $reads[$section][$this->label($name, $parameters)] = $this->describeResponse($this->sendToOffice('GET', $name, $parameters));
                }
            }
        }

        foreach (['balance', 'tickets', 'items', 'stock', 'stock-movements'] as $detail) {
            // The route itself ends the PHP process after sending the file.
            $rows = collect(app(ReportExportController::class)->getRows(Season::findOrFail(1), $detail));
            $reads['exports'][$detail] = ['columns' => array_keys($rows->first()), 'rows' => $rows->map(array_values(...))->values()->all()];
        }

        foreach ($reads as $section => $responses) {
            $this->assertMatchesRecording("reads/{$section}", $responses);
        }
    }

    private function assertEveryRouteWasRecorded(): void
    {
        $missing = collect(Route::getRoutes()->getRoutesByName())
            ->filter(fn (RegisteredRoute $route, string $name): bool => Str::startsWith($name, ['api.register.', 'api.stock.', 'bo.register.', 'bo.stock.']))
            ->keys()
            ->diff(array_keys($this->visitedRoutes))
            ->values()
            ->all();

        $this->assertSame(['bo.register.reports.season-export'], $missing, 'Add the new Register and Stock routes to this scenario.');
    }

    private function lastLossId(): int
    {
        return (int) DB::table('stock_movements')->where('type', 'loss')->max('id');
    }

    /** @param array<int, array<string, mixed>> $items */
    private function sell(int $day, string $paymentMethod, array $items, ?int $member = null, int $location = self::BAR): void
    {
        $this->pos('POST', 'api.register.tickets.store', [], [
            'operating_day_id' => $day, 'payment_method' => $paymentMethod, 'member_id' => $member, 'stock_location_id' => $location,
            'sold_at' => now('Europe/Zurich')->toIso8601String(), 'items' => $items,
        ]);
    }

    /**
     * @param  array<int|string, int|string>  $parameters
     * @param  array<string, mixed>  $body
     */
    private function pos(string $method, string $route, array $parameters = [], array $body = [], ?User $user = null): void
    {
        $this->step($method, $route, $parameters, $body, fn (): TestResponse => $this->sendToApi($method, $route, $parameters, $body, $user ?? $this->cashier));
    }

    /**
     * @param  array<int|string, int|string>  $parameters
     * @param  array<string, mixed>  $body
     */
    private function office(string $method, string $route, array $parameters = [], array $body = []): void
    {
        $this->step($method, $route, $parameters, $body, fn (): TestResponse => $this->sendToOffice($method, $route, $parameters, $body));
    }

    /**
     * @param  array<int|string, int|string>  $parameters
     * @param  array<string, mixed>  $body
     */
    private function step(string $method, string $route, array $parameters, array $body, \Closure $request): void
    {
        $this->travel(1)->minutes();
        $this->steps[] = ['request' => $method.' '.$this->label($route, $parameters), 'body' => $body] + $this->recordRequest(self::TABLES, $request);
    }

    /**
     * @param  array<int|string, int|string>  $parameters
     * @param  array<string, mixed>  $body
     */
    private function sendToApi(string $method, string $route, array $parameters, array $body, User $user): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->json($method, route($route, $parameters), $body, ['Idempotency-Key' => (string) Str::uuid()]);
    }

    /**
     * @param  array<int|string, int|string>  $parameters
     * @param  array<string, mixed>  $body
     */
    private function sendToOffice(string $method, string $route, array $parameters, array $body = []): TestResponse
    {
        session()->flush();

        return $this->actingAs($this->admin, 'web')->from('/back-office/previous-page')->call($method, route($route, $parameters), $body);
    }

    /** @param array<int|string, int|string> $parameters */
    private function label(string $route, array $parameters): string
    {
        return $parameters === [] ? $route : $route.' '.json_encode($parameters, JSON_THROW_ON_ERROR);
    }

    private function assertStepsMatch(string $name): void
    {
        $this->assertMatchesRecording($name, $this->steps);
        $this->steps = [];
    }
}
