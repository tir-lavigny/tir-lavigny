<?php

namespace App\Domains\Invoicing\Actions\CreditNotes;

use App\Domains\Invoicing\Enums\CreditNoteStatus;
use App\Domains\Invoicing\Events\CreditNoteIssued;
use App\Domains\Invoicing\Exceptions\CreditNoteNotIssuable;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\CreditNoteApplicationService;
use App\Domains\Invoicing\Services\CreditNoteBalanceCalculator;
use App\Domains\Invoicing\Services\CreditNoteCreditLimit;
use App\Domains\Invoicing\Services\CreditNoteDraftService;
use App\Domains\Invoicing\Services\CreditNoteStatusCalculator;
use App\Domains\Invoicing\Services\CustomerAccountLedger;
use App\Domains\Invoicing\Services\DocumentIssuer;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class IssueCreditNote
{
    public function __construct(
        private readonly DocumentIssuer $issuer,
        private readonly CreditNoteDraftService $draftService,
        private readonly CreditNoteCreditLimit $creditLimit,
        private readonly CreditNoteBalanceCalculator $balances,
        private readonly CreditNoteStatusCalculator $statuses,
        private readonly CreditNoteApplicationService $applications,
        private readonly CustomerAccountLedger $ledger,
        private readonly InvoiceActivityLogger $activityLogger,
    ) {}

    public function execute(CreditNote $creditNote, User $actor): CreditNote
    {
        $issued = DB::transaction(function () use ($creditNote, $actor): CreditNote {
            $locked = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($locked->invoice_id);

            if (! $locked->isDraft()) {
                throw CreditNoteNotIssuable::for($locked, 'il n’est plus un brouillon.');
            }

            if (! $invoice->isDistributable()) {
                throw CreditNoteNotIssuable::for($locked, 'la facture d’origine n’est pas émise ou a été annulée.');
            }

            if (! $locked->items()->exists()) {
                throw CreditNoteNotIssuable::for($locked, 'il ne contient aucune ligne.');
            }

            if ($locked->total_cents <= 0) {
                throw CreditNoteNotIssuable::for($locked, 'le total doit être positif.');
            }

            $remaining = $this->creditLimit->remainingFor($invoice);

            if ($locked->total_cents > $remaining) {
                throw CreditNoteNotIssuable::for($locked, 'le montant dépasse le solde de la facture pouvant encore être crédité.');
            }

            $number = $this->issuer->issue($locked, $actor, fn (string $number): array => [
                'credit_note_number' => $number,
                'status' => CreditNoteStatus::Issued,
                ...$this->draftService->snapshot($invoice),
            ]);

            $this->ledger->recordCreditNoteIssued($locked, $actor);
            $this->applications->applyAvailableToOriginalInvoice($locked, $actor);
            $this->statuses->refresh($locked);
            $this->activityLogger->record($invoice, 'credit_note.issued', $actor, metadata: [
                'credit_note_id' => $locked->id,
                'credit_note_number' => $number,
                'available_cents' => $this->balances->availableCents($locked->refresh()),
            ]);

            return $locked;
        });

        $issued->load('items', 'applications', 'document');

        event(new CreditNoteIssued($issued));

        return $issued;
    }
}
