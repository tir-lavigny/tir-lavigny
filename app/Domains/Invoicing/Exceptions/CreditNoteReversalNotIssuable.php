<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\CreditNoteReversal;
use RuntimeException;

class CreditNoteReversalNotIssuable extends RuntimeException
{
    public static function for(CreditNoteReversal $reversal, string $reason): self
    {
        return new self("L’avoir d’annulation #{$reversal->id} ne peut pas être émis : {$reason}");
    }
}
