<?php

namespace Tests\Unit\Actions\Voucher;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Vouchers\GenerateMemberBaseVouchers;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerateMemberBaseVouchersTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_for_member_creates_base_vouchers(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();
        $member = Member::factory()->create();

        $result = app(GenerateMemberBaseVouchers::class)->execute($member, $season);

        $this->assertSame(5, $result['created']);
        $this->assertSame([], $result['missing']);
        $this->assertSame(5, $member->vouchers()->count());
    }

    public function test_generate_for_passive_member_creates_nothing(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();
        $member = Member::factory()->passive()->create();

        $result = app(GenerateMemberBaseVouchers::class)->execute($member, $season);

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

        $result = app(GenerateMemberBaseVouchers::class)->execute($member, $season);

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

        $result = app(GenerateMemberBaseVouchers::class)->execute($member, $season);

        $this->assertSame(4, $result['created']);
    }

    public function test_generate_for_member_reports_missing_products(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $products['Ouverture']->delete();
        $member = Member::factory()->create();

        $result = app(GenerateMemberBaseVouchers::class)->execute($member, $season);

        $this->assertSame(['Ouverture'], $result['missing']);
        $this->assertSame(4, $result['created']);
    }

    public function test_generate_for_member_uses_season_on_its_last_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 14:00:00', 'Europe/Zurich'));
        $season = Season::factory()->create(['start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $this->createBasePackageProducts();
        $member = Member::factory()->create();

        $result = app(GenerateMemberBaseVouchers::class)->execute($member);

        $this->assertSame(5, $result['created']);
        $this->assertSame(5, $member->vouchers()->where('season_id', $season->id)->count());
    }

    public function test_generate_for_member_without_active_season_creates_nothing(): void
    {
        $this->createBasePackageProducts();
        $member = Member::factory()->create();

        $result = app(GenerateMemberBaseVouchers::class)->execute($member);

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
