<?php

namespace App\Domains\Invoicing\Exceptions;

use RuntimeException;

class InvoiceNotCreditable extends RuntimeException
{
    public static function notIssued(): self
    {
        return new self('Un avoir ne peut être créé que pour une facture émise.');
    }
}
