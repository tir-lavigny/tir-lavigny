<?php

namespace App\Domains\Register\Services;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Exceptions\BaseVoucherProductMissing;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use Illuminate\Support\Facades\Log;

/**
 * The free vouchers every active member receives for a season.
 */
class BaseVoucherPackage
{
    /** Required vouchers by product name. */
    public const COUNTS = [
        'Tir du jeudi' => 3,
        'Ouverture' => 1,
        'Challenge "La Gouille"' => 1,
    ];

    public function findProduct(string $name): ?Product
    {
        return Product::whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
    }

    /**
     * @return array<string, Product>
     *
     * @throws BaseVoucherProductMissing
     */
    public function products(): array
    {
        $products = [];

        foreach (array_keys(self::COUNTS) as $name) {
            $product = $this->findProduct($name);

            if (! $product) {
                Log::error('Base voucher product missing', [
                    'product_name' => $name,
                ]);

                throw BaseVoucherProductMissing::named($name);
            }

            $products[$name] = $product;
        }

        return $products;
    }

    /**
     * Which active members still need which vouchers.
     *
     * @param  array<string, Product>  $products
     * @return array<int, array{member_id: int, member_name: string, vouchers: array<int, array{product_name: string, count: int}>}>
     */
    public function plan(Season $season, array $products): array
    {
        $plan = [];

        foreach (Member::active()->get() as $member) {
            $vouchers = [];

            foreach (self::COUNTS as $productName => $requiredCount) {
                $missing = $this->missingCount($member, $season, $products[$productName], $requiredCount);

                if ($missing > 0) {
                    $vouchers[] = [
                        'product_name' => $productName,
                        'count' => $missing,
                    ];
                }
            }

            if (count($vouchers) > 0) {
                $plan[] = [
                    'member_id' => $member->id,
                    'member_name' => $member->first_name.' '.$member->last_name,
                    'vouchers' => $vouchers,
                ];
            }
        }

        return $plan;
    }

    /**
     * A deleted voucher counts as received: it is not given again.
     */
    public function missingCount(Member $member, Season $season, Product $product, int $requiredCount): int
    {
        $existingCount = Voucher::where('member_id', $member->id)
            ->where('season_id', $season->id)
            ->where('product_id', $product->id)
            ->withTrashed()
            ->count();

        return $requiredCount - $existingCount;
    }

    public function createVoucher(int $memberId, Season $season, Product $product): void
    {
        Voucher::create([
            'discount_percent' => 100.00,
            'discount_fixed' => null,
            'product_id' => $product->id,
            'season_id' => $season->id,
            'member_id' => $memberId,
        ]);
    }
}
