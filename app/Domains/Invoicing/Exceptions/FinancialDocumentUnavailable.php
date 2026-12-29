<?php

namespace App\Domains\Invoicing\Exceptions;

use RuntimeException;

class FinancialDocumentUnavailable extends RuntimeException
{
    public static function make(): self
    {
        return new self('Le PDF archivé est introuvable.');
    }
}
