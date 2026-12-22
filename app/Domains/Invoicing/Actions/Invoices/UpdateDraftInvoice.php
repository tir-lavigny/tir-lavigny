<?php

namespace App\Domains\Invoicing\Actions\Invoices;

use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Exceptions\InvoiceNotDraft;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Domains\Invoicing\Services\InvoiceDraftService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateDraftInvoice
{
    public function __construct(
        private readonly InvoiceDraftService $draftService,
        private readonly InvoiceActivityLogger $activityLogger,
    ) {}

    public function execute(Invoice $invoice, InvoiceData $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $actor): Invoice {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status !== InvoiceStatus::Draft) {
                throw InvoiceNotDraft::for($locked);
            }

            if (! $locked->isEditable()) {
                throw InvoiceNotDraft::managedBySource($locked);
            }

            $billingCustomer = BillingCustomer::query()->whereKey($data->billingCustomerId)->firstOrFail();
            $prepared = $this->draftService->prepareItems($data->lines);

            $locked->update([
                'billing_customer_id' => $billingCustomer->id,
                'type' => $data->type ?? $locked->type,
                'delivery_method' => $data->deliveryMethod,
                'issue_date' => $data->issueDate,
                'due_date' => $data->dueDate,
                'subtotal_cents' => $prepared['subtotal_cents'],
                'total_cents' => $prepared['total_cents'],
                ...$this->draftService->recipientSnapshot($billingCustomer),
            ]);

            $this->draftService->replaceItems($locked, $prepared['lines']);
            $this->activityLogger->record($locked, 'invoice.updated', $actor);

            return $locked->load('items');
        });
    }
}
