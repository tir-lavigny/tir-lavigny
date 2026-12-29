<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\Invoice;
use RuntimeException;

class InvoiceNotDraft extends RuntimeException
{
    public static function for(Invoice $invoice): self
    {
        return new self("La facture #{$invoice->id} n’est plus un brouillon.");
    }

    public static function managedBySource(Invoice $invoice): self
    {
        return new self("La facture #{$invoice->id} a été générée automatiquement et se modifie depuis son origine.");
    }
}
