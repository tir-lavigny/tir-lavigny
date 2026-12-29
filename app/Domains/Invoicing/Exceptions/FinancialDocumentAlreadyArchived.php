<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\FinancialDocument;
use RuntimeException;

class FinancialDocumentAlreadyArchived extends RuntimeException
{
    public static function for(FinancialDocument $document): self
    {
        return new self("Le PDF #{$document->id} est déjà archivé et ne peut pas être remplacé.");
    }
}
