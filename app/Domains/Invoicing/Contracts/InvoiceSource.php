<?php

namespace App\Domains\Invoicing\Contracts;

use App\Domains\Invoicing\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A model that generates invoices, set as the source of each of them. Its drafts are corrected from
 * the source, not from the invoice.
 *
 * @phpstan-require-extends Model
 */
interface InvoiceSource
{
    public function invoiceSourceLabel(): string;

    public function invoiceSourceUrl(): string;

    /**
     * Called in the transaction that deleted the draft. The source has been locked before the
     * invoice: its own actions must take their locks in the same order to avoid deadlocks.
     */
    public function draftInvoiceDeleted(Invoice $invoice, User $actor): void;
}
