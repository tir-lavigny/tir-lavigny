<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\CreditNoteReversal;
use RuntimeException;

class CreditNoteReversalNotDraft extends RuntimeException
{
    public static function for(CreditNoteReversal $reversal): self
    {
        return new self("L’avoir d’annulation #{$reversal->id} n’est plus un brouillon.");
    }
}
