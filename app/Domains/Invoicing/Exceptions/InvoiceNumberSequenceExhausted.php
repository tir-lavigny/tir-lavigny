<?php

namespace App\Domains\Invoicing\Exceptions;

use RuntimeException;

class InvoiceNumberSequenceExhausted extends RuntimeException
{
    public static function forYear(int $year): self
    {
        return new self("Tous les numéros disponibles pour {$year} ont été utilisés.");
    }
}
