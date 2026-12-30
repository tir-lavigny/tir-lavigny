<?php

namespace App\Domains\Catalog\Exceptions;

use LogicException;

class CorrectionProductProtected extends LogicException
{
    public static function product(): self
    {
        return new self('Le produit Correction est protégé.');
    }

    public static function category(): self
    {
        return new self('La catégorie contient le produit Correction protégé.');
    }
}
