<?php

namespace App\Domains\Invoicing\Actions\Invoices;

use App\Domains\Invoicing\Enums\FinancialDocumentType;
use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Events\InvoiceIssued;
use App\Domains\Invoicing\Exceptions\InvoiceNotIssuable;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\BillingAddressValidator;
use App\Domains\Invoicing\Services\CustomerAccountLedger;
use App\Domains\Invoicing\Services\DocumentNumberGenerator;
use App\Domains\Invoicing\Services\FinancialDocumentArchiver;
use App\Domains\Invoicing\Services\FinancialDocumentGenerator;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Domains\Invoicing\Services\InvoiceBalanceCalculator;
use App\Domains\Invoicing\Services\InvoiceDraftService;
use App\Domains\Invoicing\Services\InvoicingSettingsService;
use App\Domains\Invoicing\Services\PaymentReferenceGenerator;
use App\Domains\Invoicing\Support\IssueDateWindow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class IssueInvoice
{
    public function __construct(
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly InvoiceDraftService $draftService,
        private readonly InvoiceActivityLogger $activityLogger,
        private readonly CustomerAccountLedger $ledger,
        private readonly InvoicingSettingsService $settings,
        private readonly PaymentReferenceGenerator $references,
        private readonly FinancialDocumentGenerator $documents,
        private readonly FinancialDocumentArchiver $archiver,
        private readonly InvoiceBalanceCalculator $balances,
        private readonly BillingAddressValidator $addressValidator,
    ) {}

    public function execute(Invoice $invoice, User $actor): Invoice
    {
        $this->settings->assertConfigured();

        $issued = DB::transaction(function () use ($invoice, $actor): Invoice {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($locked->status !== InvoiceStatus::Draft) {
                throw InvoiceNotIssuable::for($locked, 'elle n’est plus un brouillon.');
            }

            if (! $locked->items()->exists()) {
                throw InvoiceNotIssuable::for($locked, 'elle ne contient aucune ligne.');
            }

            if ($locked->subtotal_cents <= 0) {
                throw InvoiceNotIssuable::for($locked, 'le sous-total doit être positif.');
            }

            if ($locked->total_cents < 0) {
                throw InvoiceNotIssuable::for($locked, 'le total ne peut pas être négatif.');
            }

            if ($locked->due_date === null) {
                throw InvoiceNotIssuable::for($locked, 'la date d’échéance est obligatoire.');
            }

            $issueDate = $locked->issue_date ?? now()->startOfDay();

            if (! IssueDateWindow::contains($issueDate)) {
                throw InvoiceNotIssuable::for($locked, IssueDateWindow::requirement());
            }

            if ($locked->due_date->lt($issueDate)) {
                throw InvoiceNotIssuable::for($locked, 'la date d’échéance est antérieure à la date d’émission.');
            }

            $billingCustomer = $locked->billingCustomer()->firstOrFail();

            if ($billingCustomer->isClosed()) {
                throw InvoiceNotIssuable::for($locked, 'le client de facturation est clôturé.');
            }

            $snapshot = $this->draftService->recipientSnapshot($billingCustomer);

            if ($locked->delivery_method === InvoiceDeliveryMethod::Email && blank($snapshot['recipient_email'])) {
                throw InvoiceNotIssuable::for($locked, 'le client n’a pas d’adresse email pour l’envoi par email.');
            }

            $addressErrors = $this->addressValidator->errors($billingCustomer);

            if ($addressErrors !== []) {
                throw InvoiceNotIssuable::for($locked, Str::lcfirst(implode(' ', $addressErrors)));
            }

            $invoiceNumber = $this->numberGenerator->allocate(FinancialDocumentType::Invoice, (int) $issueDate->format('Y'));
            $paymentReference = $this->references->forInvoiceNumber($invoiceNumber);

            $locked->update([
                'invoice_number' => $invoiceNumber,
                'status' => InvoiceStatus::Issued,
                'issue_date' => $issueDate,
                'issued_at' => now(),
                'payment_reference' => $paymentReference,
                ...$this->settings->creditorSnapshot(),
                ...$snapshot,
            ]);

            $locked->load('items');

            try {
                $pdf = $this->documents->invoice($locked);
            } catch (Throwable $exception) {
                report($exception);

                Log::error('Invoice PDF generation failed', [
                    'invoice_id' => $locked->id,
                    'invoice_number' => $invoiceNumber,
                    'user_id' => $actor->id,
                    'exception' => $exception,
                ]);

                throw InvoiceNotIssuable::for($locked, 'le document PDF n’a pas pu être généré.');
            }

            $this->archiver->queue($locked, $pdf, 'invoices', "{$invoiceNumber}.pdf");

            $this->ledger->recordInvoiceIssued($locked, $actor);
            $this->activityLogger->record($locked, 'invoice.issued', $actor, metadata: [
                'invoice_number' => $invoiceNumber,
                'payment_reference' => $paymentReference,
            ]);

            return $locked->total_cents === 0 ? $this->balances->refreshStatus($locked) : $locked;
        });

        $issued->load('items', 'document');

        event(new InvoiceIssued($issued));

        return $issued;
    }
}
