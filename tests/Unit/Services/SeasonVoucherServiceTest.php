<?php

namespace Tests\Unit\Services;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Voucher;
use App\Domains\Register\Services\SeasonVoucherService;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SeasonVoucherServiceTest extends TestCase
{
    use RefreshDatabase;

    private SeasonVoucherService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SeasonVoucherService;
    }

    // ── getBasePackage ──────────────────────────────────────────────────────

    public function test_get_base_package_returns_expected_products(): void
    {
        $package = $this->service->getBasePackage();

        $this->assertArrayHasKey('Tir du jeudi', $package);
        $this->assertArrayHasKey('Ouverture', $package);
        $this->assertArrayHasKey('Challenge "La Gouille"', $package);
        $this->assertEquals(3, $package['Tir du jeudi']);
        $this->assertEquals(1, $package['Ouverture']);
        $this->assertEquals(1, $package['Challenge "La Gouille"']);
    }

    // ── resolveProducts ─────────────────────────────────────────────────────

    public function test_resolve_products_returns_matching_models(): void
    {
        $category = Category::factory()->create(['is_restricted' => false]);
        Product::factory()->create(['name' => 'Tir du jeudi', 'category_id' => $category->id]);
        Product::factory()->create(['name' => 'Ouverture', 'category_id' => $category->id]);
        Product::factory()->create(['name' => 'Challenge "La Gouille"', 'category_id' => $category->id]);

        $products = $this->service->resolveProducts($this->service->getBasePackage());

        $this->assertCount(3, $products);
        $this->assertArrayHasKey('Tir du jeudi', $products);
        $this->assertArrayHasKey('Ouverture', $products);
        $this->assertArrayHasKey('Challenge "La Gouille"', $products);
    }

    public function test_resolve_products_is_case_insensitive(): void
    {
        $category = Category::factory()->create(['is_restricted' => false]);
        Product::factory()->create(['name' => 'tir du jeudi', 'category_id' => $category->id]);
        Product::factory()->create(['name' => 'OUVERTURE', 'category_id' => $category->id]);
        Product::factory()->create(['name' => 'challenge "la gouille"', 'category_id' => $category->id]);

        $products = $this->service->resolveProducts($this->service->getBasePackage());

        $this->assertCount(3, $products);
    }

    public function test_resolve_products_throws_when_product_missing(): void
    {
        $this->expectException(HttpException::class);

        $this->service->resolveProducts($this->service->getBasePackage());
    }

    // ── computePlan ─────────────────────────────────────────────────────────

    public function test_compute_plan_returns_empty_for_no_members(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();

        $plan = $this->service->computePlan($season, $this->service->getBasePackage(), $products);

        $this->assertEmpty($plan);
    }

    public function test_compute_plan_includes_active_members(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        Member::factory()->count(3)->create();

        $plan = $this->service->computePlan($season, $this->service->getBasePackage(), $products);

        $this->assertCount(3, $plan);
    }

    public function test_compute_plan_excludes_passive_members(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        Member::factory()->passive()->create();

        $plan = $this->service->computePlan($season, $this->service->getBasePackage(), $products);

        $this->assertEmpty($plan);
    }

    public function test_compute_plan_excludes_members_with_all_vouchers(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();

        Voucher::factory()->percent()->count(3)->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Tir du jeudi']->id,
        ]);
        Voucher::factory()->percent()->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Ouverture']->id,
        ]);
        Voucher::factory()->percent()->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Challenge "La Gouille"']->id,
        ]);

        $plan = $this->service->computePlan($season, $this->service->getBasePackage(), $products);

        $this->assertEmpty($plan);
    }

    public function test_compute_plan_calculates_missing_count(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();

        Voucher::factory()->percent()->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Tir du jeudi']->id,
        ]);

        $plan = $this->service->computePlan($season, $this->service->getBasePackage(), $products);

        $this->assertCount(1, $plan);
        $this->assertEquals($member->id, $plan[0]['member_id']);
        $this->assertEquals([
            ['product_name' => 'Tir du jeudi', 'count' => 2],
            ['product_name' => 'Ouverture', 'count' => 1],
            ['product_name' => 'Challenge "La Gouille"', 'count' => 1],
        ], $plan[0]['vouchers']);
    }

    public function test_compute_plan_includes_soft_deleted_vouchers_in_count(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();

        $voucher = Voucher::factory()->percent()->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Ouverture']->id,
        ]);
        $voucher->delete();

        $plan = $this->service->computePlan($season, $this->service->getBasePackage(), $products);

        $this->assertEquals($member->id, $plan[0]['member_id']);
        $this->assertEquals([
            ['product_name' => 'Tir du jeudi', 'count' => 3],
            ['product_name' => 'Challenge "La Gouille"', 'count' => 1],
        ], $plan[0]['vouchers']);
    }

    // ── generateBaseVouchers ────────────────────────────────────────────────

    public function test_generate_creates_vouchers_for_all_members(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();
        Member::factory()->count(3)->create();

        $this->service->generateBaseVouchers($season, $this->service->getBasePackage());

        $this->assertDatabaseCount('vouchers', 15);
    }

    public function test_generate_skips_members_with_all_vouchers(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();

        foreach ($products as $productName => $product) {
            $count = match ($productName) {
                'Tir du jeudi' => 3,
                'Ouverture' => 1,
                'Challenge "La Gouille"' => 1,
            };
            Voucher::factory()->percent()->count($count)->create([
                'member_id' => $member->id,
                'season_id' => $season->id,
                'product_id' => $product->id,
            ]);
        }

        $this->service->generateBaseVouchers($season, $this->service->getBasePackage());

        $this->assertDatabaseCount('vouchers', 5);
    }

    public function test_generate_creates_only_missing_vouchers(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();

        Voucher::factory()->percent()->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Ouverture']->id,
        ]);

        $this->service->generateBaseVouchers($season, $this->service->getBasePackage());

        $this->assertDatabaseCount('vouchers', 5);
    }

    public function test_generate_sets_correct_discount_percent(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();
        Member::factory()->create();

        $this->service->generateBaseVouchers($season, $this->service->getBasePackage());

        $this->assertDatabaseHas('vouchers', [
            'discount_percent' => 100.00,
            'discount_fixed_cents' => null,
        ]);
    }

    public function test_generate_sets_correct_foreign_keys(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();

        $this->service->generateBaseVouchers($season, $this->service->getBasePackage());

        foreach ($products as $productName => $product) {
            $count = match ($productName) {
                'Tir du jeudi' => 3,
                'Ouverture' => 1,
                'Challenge "La Gouille"' => 1,
            };
            $this->assertEquals($count, Voucher::where([
                'product_id' => $product->id,
                'season_id' => $season->id,
                'member_id' => $member->id,
            ])->count());
        }
    }

    public function test_generate_handles_missing_product(): void
    {
        $season = Season::factory()->create();

        $this->expectException(HttpException::class);
        $this->service->generateBaseVouchers($season, $this->service->getBasePackage());
    }

    public function test_generate_no_members_returns_no_vouchers(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();

        $this->service->generateBaseVouchers($season, $this->service->getBasePackage());

        $this->assertDatabaseCount('vouchers', 0);
    }

    public function test_generate_for_member_creates_base_vouchers(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();
        $member = Member::factory()->create();

        $result = $this->service->generateBaseVouchersForMember($member, $season);

        $this->assertSame(5, $result['created']);
        $this->assertSame([], $result['missing']);
        $this->assertSame(5, $member->vouchers()->count());
    }

    public function test_generate_for_passive_member_creates_nothing(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();
        $member = Member::factory()->passive()->create();

        $result = $this->service->generateBaseVouchersForMember($member, $season);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $member->vouchers()->count());
    }

    public function test_generate_for_member_creates_only_missing_vouchers(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();

        Voucher::factory()->percent()->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Ouverture']->id,
        ]);

        $result = $this->service->generateBaseVouchersForMember($member, $season);

        $this->assertSame(4, $result['created']);
        $this->assertSame(5, $member->vouchers()->count());
    }

    public function test_generate_for_member_does_not_replace_deleted_vouchers(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();
        Voucher::factory()->percent()->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Ouverture']->id,
        ])->delete();

        $result = $this->service->generateBaseVouchersForMember($member, $season);

        $this->assertSame(4, $result['created']);
    }

    public function test_generate_for_member_reports_missing_products(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $products['Ouverture']->delete();
        $member = Member::factory()->create();

        $result = $this->service->generateBaseVouchersForMember($member, $season);

        $this->assertSame(['Ouverture'], $result['missing']);
        $this->assertSame(4, $result['created']);
    }

    public function test_generate_for_member_uses_season_on_its_last_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 14:00:00', 'Europe/Zurich'));
        $season = Season::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $this->createBasePackageProducts();
        $member = Member::factory()->create();

        $result = $this->service->generateBaseVouchersForMember($member);

        $this->assertSame(5, $result['created']);
        $this->assertSame(5, $member->vouchers()->where('season_id', $season->id)->count());
    }

    public function test_generate_for_member_without_active_season_creates_nothing(): void
    {
        $this->createBasePackageProducts();
        $member = Member::factory()->create();

        $result = $this->service->generateBaseVouchersForMember($member);

        $this->assertSame(0, $result['created']);
        $this->assertSame(0, $member->vouchers()->count());
    }

    private function createBasePackageProducts(): array
    {
        $category = Category::factory()->create(['is_restricted' => false]);

        return [
            'Tir du jeudi' => Product::factory()->create(['name' => 'Tir du jeudi', 'category_id' => $category->id]),
            'Ouverture' => Product::factory()->create(['name' => 'Ouverture', 'category_id' => $category->id]),
            'Challenge "La Gouille"' => Product::factory()->create(['name' => 'Challenge "La Gouille"', 'category_id' => $category->id]),
        ];
    }
}
