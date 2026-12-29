<?php

namespace App\Domains\Register\Exceptions;

use RuntimeException;

class BaseVoucherProductMissing extends RuntimeException
{
    public static function named(string $productName): self
    {
        return new self("Produit introuvable : {$productName}");
    }
}
