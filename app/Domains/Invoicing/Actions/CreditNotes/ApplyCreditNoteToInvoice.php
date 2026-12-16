<?php

namespace App\Domains\Invoicing\Actions\CreditNotes;

use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Exceptions\CreditNoteNotApplicable;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteApplication;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\CreditNoteApplicationService;
use App\Domains\Invoicing\Services\CreditNoteBalanceCalculator;
use App\Domains\Invoicing\Services\InvoiceBalanceCalculator;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ApplyCreditNoteToInvoice
{
    public function __construct(
        private readonly CreditNoteApplicationService $applications,
        private readonly CreditNoteBalanceCalculator $creditNoteBalances,
        private readonly InvoiceBalanceCalculator $invoiceBalances,
    ) {}

    public function execute(CreditNote $creditNote, Invoice $invoice, int $amountCents, User $actor): CreditNoteApplication
    {
        return DB::transaction(function () use ($creditNote, $invoice, $amountCents, $actor): CreditNoteApplication {
            $lockedNote = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);
            $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if (! $lockedNote->isIssued()) {
                throw CreditNoteNotApplicable::for($lockedNote, 'l’avoir n’est pas émis.');
            }

            if ($lockedNote->billing_customer_id !== $lockedInvoice->billing_customer_id) {
                throw CreditNoteNotApplicable::for($lockedNote, 'les factures appartiennent à des clients différents.');
            }

            if (in_array($lockedInvoice->status, [InvoiceStatus::Draft, InvoiceStatus::Cancelled], true)) {
                throw CreditNoteNotApplicable::for($lockedNote, 'la facture choisie ne peut pas recevoir d’avoir.');
            }

            if ($amountCents <= 0) {
                throw CreditNoteNotApplicable::for($lockedNote, 'le montant doit être positif.');
            }

            if ($amountCents > $this->creditNoteBalances->availableCents($lockedNote)) {
                throw CreditNoteNotApplicable::for($lockedNote, 'le montant dépasse le crédit disponible.');
            }

            if ($amountCents > $this->invoiceBalances->outstandingCents($lockedInvoice)) {
                throw CreditNoteNotApplicable::for($lockedNote, 'le montant dépasse le solde restant à payer de la facture.');
            }

            return $this->applications->apply($lockedNote, $lockedInvoice, $amountCents, $actor);
        });
    }
}
