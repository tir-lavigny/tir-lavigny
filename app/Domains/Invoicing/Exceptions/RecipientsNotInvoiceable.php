<?php

namespace App\Domains\Invoicing\Exceptions;

use RuntimeException;

class RecipientsNotInvoiceable extends RuntimeException
{
    /**
     * @param  array<int, string>  $reasons
     */
    public static function because(array $reasons): self
    {
        return new self('Aucun brouillon n’a été créé. '.implode(' ', $reasons));
    }
}
