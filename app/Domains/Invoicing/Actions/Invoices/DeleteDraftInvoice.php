<?php

namespace App\Domains\Invoicing\Actions\Invoices;

use App\Domains\Invoicing\Contracts\InvoiceSource;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Exceptions\InvoiceNotDraft;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteDraftInvoice
{
    public function __construct(
        private readonly InvoiceActivityLogger $activityLogger,
    ) {}

    /**
     * The source is locked before the invoice, as in its own actions, to avoid deadlocks.
     */
    public function execute(Invoice $invoice, User $actor): void
    {
        DB::transaction(function () use ($invoice, $actor): void {
            $source = $invoice->hasSource() ? $invoice->source()->lockForUpdate()->first() : null;
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status !== InvoiceStatus::Draft) {
                throw InvoiceNotDraft::for($locked);
            }

            // Deleting the invoice clears the invoice_id of its logs: only the metadata still identifies it.
            $this->activityLogger->record($locked, 'invoice.deleted', $actor, metadata: [
                'invoice_id' => $locked->id,
                'billing_customer_id' => $locked->billing_customer_id,
                'source_type' => $locked->source_type,
                'source_id' => $locked->source_id,
                'type' => $locked->type->value,
                'total_cents' => $locked->total_cents,
            ]);
            $locked->delete();

            if ($source instanceof InvoiceSource) {
                $source->draftInvoiceDeleted($locked, $actor);
            }
        });
    }
}
