<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\CreditNote;
use RuntimeException;

class CreditNoteNotIssuable extends RuntimeException
{
    public static function for(CreditNote $creditNote, string $reason): self
    {
        return new self("L’avoir #{$creditNote->id} ne peut pas être émis : {$reason}");
    }
}
