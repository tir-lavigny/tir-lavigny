<?php

namespace App\Domains\Register\Exceptions;

use RuntimeException;

class CorrectionNotPossible extends RuntimeException
{
    public static function productMissing(): self
    {
        return new self('Le produit Correction est introuvable.');
    }

    public static function noActiveStockLocation(): self
    {
        return new self('Aucun emplacement de stock actif.');
    }
}
