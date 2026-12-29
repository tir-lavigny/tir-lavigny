<?php

namespace App\Domains\Stock\Contracts;

use Illuminate\Database\Eloquent\Model;

/**
 * A model of another domain that causes stock movements and is named in the stock export.
 *
 * @phpstan-require-extends Model
 */
interface StockMovementSource
{
    public static function stockMovementLabel(int $id): string;
}
