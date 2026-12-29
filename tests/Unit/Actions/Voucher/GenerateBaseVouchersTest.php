<?php

namespace Tests\Unit\Actions\Voucher;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Vouchers\GenerateBaseVouchers;
use App\Domains\Register\Exceptions\BaseVoucherProductMissing;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerateBaseVouchersTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_creates_vouchers_for_all_members(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();
        Member::factory()->count(3)->create();

        app(GenerateBaseVouchers::class)->execute($season);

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

        app(GenerateBaseVouchers::class)->execute($season);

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

        app(GenerateBaseVouchers::class)->execute($season);

        $this->assertDatabaseCount('vouchers', 5);
    }

    public function test_generate_sets_correct_discount_percent(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();
        Member::factory()->create();

        app(GenerateBaseVouchers::class)->execute($season);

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

        app(GenerateBaseVouchers::class)->execute($season);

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

        $this->expectException(BaseVoucherProductMissing::class);
        app(GenerateBaseVouchers::class)->execute($season);
    }

    public function test_generate_no_members_returns_no_vouchers(): void
    {
        $season = Season::factory()->create();
        $this->createBasePackageProducts();

        app(GenerateBaseVouchers::class)->execute($season);

        $this->assertDatabaseCount('vouchers', 0);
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
