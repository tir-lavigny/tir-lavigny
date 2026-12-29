<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\CreditNote;
use RuntimeException;

class CreditNoteNotDraft extends RuntimeException
{
    public static function for(CreditNote $creditNote): self
    {
        return new self("L’avoir #{$creditNote->id} n’est plus un brouillon.");
    }
}
