<?php

namespace App\Domains\Invoicing\Actions\Invoices;

use App\Domains\Invoicing\Contracts\InvoiceSource;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Enums\Currency;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Enums\InvoiceType;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Domains\Invoicing\Services\InvoiceDraftService;
use App\Domains\Invoicing\Services\InvoicingSettingsService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateInvoice
{
    public function __construct(
        private readonly InvoiceDraftService $draftService,
        private readonly InvoiceActivityLogger $activityLogger,
        private readonly InvoicingSettingsService $settings,
    ) {}

    public function execute(InvoiceData $data, User $actor, ?InvoiceSource $source = null): Invoice
    {
        $this->settings->assertConfigured();

        return DB::transaction(function () use ($data, $actor, $source): Invoice {
            $billingCustomer = BillingCustomer::query()->whereKey($data->billingCustomerId)->firstOrFail();
            $prepared = $this->draftService->prepareItems($data->lines);

            $invoice = Invoice::create([
                'billing_customer_id' => $billingCustomer->id,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'type' => $data->type ?? InvoiceType::OneOff,
                'status' => InvoiceStatus::Draft,
                'delivery_method' => $data->deliveryMethod,
                'issue_date' => $data->issueDate,
                'due_date' => $data->dueDate,
                'currency' => Currency::CHF,
                'subtotal_cents' => $prepared['subtotal_cents'],
                'total_cents' => $prepared['total_cents'],
                ...$this->draftService->recipientSnapshot($billingCustomer),
                'created_by' => $actor->id,
            ]);

            $this->draftService->createItems($invoice, $prepared['lines']);
            $this->activityLogger->record($invoice, 'invoice.created', $actor);

            return $invoice->load('items');
        });
    }
}
