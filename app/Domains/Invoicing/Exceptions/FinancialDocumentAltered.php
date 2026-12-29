<?php

namespace App\Domains\Invoicing\Exceptions;

use RuntimeException;

class FinancialDocumentAltered extends RuntimeException
{
    public static function make(): self
    {
        return new self('Le PDF archivé ne correspond plus au document émis. Contactez un administrateur.');
    }
}
