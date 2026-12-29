<?php

namespace App\Domains\Catalog\Services;

use App\Domains\Catalog\Models\PriceList;
use App\Domains\Catalog\Models\PriceListItem;
use App\Domains\Catalog\Models\Product;
use App\Support\Money;

/**
 * Compares the prices of a list with those of the catalog.
 */
class PriceListComparison
{
    /**
     * @return array{rows: list<array{product_id: int, product_name: string, category_name: string|null, current_price: float|null, new_price: float|null, status: string}>, summary: array{changed: int, unchanged: int, missing: int, not_in_list: int}}
     */
    public function preview(PriceList $list): array
    {
        $items = $list->itemsWithDeletedProducts();
        $listedProductIds = $items->pluck('product_id')->all();
        $rows = [];
        $summary = ['changed' => 0, 'unchanged' => 0, 'missing' => 0, 'not_in_list' => 0];

        foreach ($items as $item) {
            $product = $item->product;
            $status = $this->statusFor($item, $product);

            if ($status === 'changed') {
                $summary['changed']++;
            } elseif ($status === 'unchanged') {
                $summary['unchanged']++;
            } else {
                $summary['missing']++;
            }

            $rows[] = [
                'product_id' => $item->product_id,
                'product_name' => $product === null ? 'Produit supprimé' : $product->name,
                'category_name' => $product?->category?->name,
                'current_price' => $product === null || $product->trashed() ? null : Money::toFloat($product->unit_price_cents),
                'new_price' => Money::toFloat($item->unit_price_cents),
                'status' => $status,
            ];
        }

        $productsNotInList = Product::query()
            ->with('category')
            ->whereNotIn('id', $listedProductIds)
            ->orderBy('name')
            ->get();

        foreach ($productsNotInList as $product) {
            $summary['not_in_list']++;
            $rows[] = [
                'product_id' => $product->id,
                'product_name' => $product->name,
                'category_name' => $product->category?->name,
                'current_price' => Money::toFloat($product->unit_price_cents),
                'new_price' => null,
                'status' => 'not_in_list',
            ];
        }

        usort($rows, fn (array $a, array $b): int => strcmp($a['product_name'], $b['product_name']));

        return ['rows' => $rows, 'summary' => $summary];
    }

    /**
     * @param  array<int, int>|null  $allProductIds
     * @return array{changed: int, missing: int, not_in_list: int}
     */
    public function drift(PriceList $list, ?array $allProductIds = null): array
    {
        $items = $list->relationLoaded('items') ? $list->items : $list->itemsWithDeletedProducts();
        $listedProductIds = $items->pluck('product_id')->all();

        $changed = 0;
        $missing = 0;

        foreach ($items as $item) {
            $status = $this->statusFor($item, $item->product);

            if ($status === 'changed') {
                $changed++;
            } elseif ($status === 'missing') {
                $missing++;
            }
        }

        $allProductIds ??= Product::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return [
            'changed' => $changed,
            'missing' => $missing,
            'not_in_list' => count(array_diff($allProductIds, $listedProductIds)),
        ];
    }

    private function statusFor(PriceListItem $item, ?Product $product): string
    {
        if ($product === null || $product->trashed()) {
            return 'missing';
        }

        return $product->unit_price_cents === $item->unit_price_cents ? 'unchanged' : 'changed';
    }
}
