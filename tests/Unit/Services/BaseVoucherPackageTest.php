<?php

namespace Tests\Unit\Services;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Exceptions\BaseVoucherProductMissing;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Voucher;
use App\Domains\Register\Services\BaseVoucherPackage;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BaseVoucherPackageTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_returns_matching_models(): void
    {
        $category = Category::factory()->create(['is_restricted' => false]);
        Product::factory()->create(['name' => 'Tir du jeudi', 'category_id' => $category->id]);
        Product::factory()->create(['name' => 'Ouverture', 'category_id' => $category->id]);
        Product::factory()->create(['name' => 'Challenge "La Gouille"', 'category_id' => $category->id]);

        $products = (new BaseVoucherPackage)->products();

        $this->assertCount(3, $products);
        $this->assertArrayHasKey('Tir du jeudi', $products);
        $this->assertArrayHasKey('Ouverture', $products);
        $this->assertArrayHasKey('Challenge "La Gouille"', $products);
    }

    public function test_products_is_case_insensitive(): void
    {
        $category = Category::factory()->create(['is_restricted' => false]);
        Product::factory()->create(['name' => 'tir du jeudi', 'category_id' => $category->id]);
        Product::factory()->create(['name' => 'OUVERTURE', 'category_id' => $category->id]);
        Product::factory()->create(['name' => 'challenge "la gouille"', 'category_id' => $category->id]);

        $products = (new BaseVoucherPackage)->products();

        $this->assertCount(3, $products);
    }

    public function test_products_throws_when_product_missing(): void
    {
        $this->expectException(BaseVoucherProductMissing::class);

        (new BaseVoucherPackage)->products();
    }

    public function test_plan_returns_empty_for_no_members(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();

        $plan = (new BaseVoucherPackage)->plan($season, $products);

        $this->assertEmpty($plan);
    }

    public function test_plan_includes_active_members(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        Member::factory()->count(3)->create();

        $plan = (new BaseVoucherPackage)->plan($season, $products);

        $this->assertCount(3, $plan);
    }

    public function test_plan_excludes_passive_members(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        Member::factory()->passive()->create();

        $plan = (new BaseVoucherPackage)->plan($season, $products);

        $this->assertEmpty($plan);
    }

    public function test_plan_excludes_members_with_all_vouchers(): void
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

        $plan = (new BaseVoucherPackage)->plan($season, $products);

        $this->assertEmpty($plan);
    }

    public function test_plan_calculates_missing_count(): void
    {
        $season = Season::factory()->create();
        $products = $this->createBasePackageProducts();
        $member = Member::factory()->create();

        Voucher::factory()->percent()->create([
            'member_id' => $member->id,
            'season_id' => $season->id,
            'product_id' => $products['Tir du jeudi']->id,
        ]);

        $plan = (new BaseVoucherPackage)->plan($season, $products);

        $this->assertCount(1, $plan);
        $this->assertEquals($member->id, $plan[0]['member_id']);
        $this->assertEquals([
            ['product_name' => 'Tir du jeudi', 'count' => 2],
            ['product_name' => 'Ouverture', 'count' => 1],
            ['product_name' => 'Challenge "La Gouille"', 'count' => 1],
        ], $plan[0]['vouchers']);
    }

    public function test_plan_includes_soft_deleted_vouchers_in_count(): void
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

        $plan = (new BaseVoucherPackage)->plan($season, $products);

        $this->assertEquals($member->id, $plan[0]['member_id']);
        $this->assertEquals([
            ['product_name' => 'Tir du jeudi', 'count' => 3],
            ['product_name' => 'Challenge "La Gouille"', 'count' => 1],
        ], $plan[0]['vouchers']);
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
