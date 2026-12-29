<?php

namespace App\Domains\Stock\Exceptions;

use App\Domains\Stock\Models\StockCount;
use RuntimeException;

class StockCountAlreadyCompleted extends RuntimeException
{
    public static function for(StockCount $count): self
    {
        return new self("Stock count #{$count->id} has already been completed.");
    }
}
