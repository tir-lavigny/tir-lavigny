<?php

namespace App\Domains\Catalog\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class ProductProduct extends Pivot
{
    protected $table = 'product_product';

    protected $casts = [
        'quantity' => 'integer',
    ];
}
