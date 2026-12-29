<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\Invoice;
use RuntimeException;

class InvoiceNotCancellable extends RuntimeException
{
    public static function for(Invoice $invoice, string $reason): self
    {
        $reference = $invoice->invoice_number ?? "#{$invoice->id}";

        return new self("La facture {$reference} ne peut pas être annulée : {$reason}");
    }
}
