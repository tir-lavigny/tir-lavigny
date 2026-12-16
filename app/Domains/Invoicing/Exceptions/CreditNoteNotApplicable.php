<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\CreditNote;
use RuntimeException;

class CreditNoteNotApplicable extends RuntimeException
{
    public static function for(CreditNote $creditNote, string $reason): self
    {
        $reference = $creditNote->credit_note_number ?? "#{$creditNote->id}";

        return new self("Opération impossible sur l’avoir {$reference} : {$reason}");
    }
}
