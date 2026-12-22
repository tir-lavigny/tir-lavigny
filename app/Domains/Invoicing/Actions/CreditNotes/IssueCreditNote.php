<?php

namespace App\Domains\Invoicing\Actions\CreditNotes;

use App\Domains\Invoicing\Enums\CreditNoteStatus;
use App\Domains\Invoicing\Enums\FinancialDocumentType;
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
use App\Domains\Invoicing\Services\DocumentNumberGenerator;
use App\Domains\Invoicing\Services\FinancialDocumentArchiver;
use App\Domains\Invoicing\Services\FinancialDocumentGenerator;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Domains\Invoicing\Support\IssueDateWindow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class IssueCreditNote
{
    public function __construct(
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly CreditNoteDraftService $draftService,
        private readonly CreditNoteCreditLimit $creditLimit,
        private readonly CreditNoteBalanceCalculator $balances,
        private readonly CreditNoteStatusCalculator $statuses,
        private readonly CreditNoteApplicationService $applications,
        private readonly CustomerAccountLedger $ledger,
        private readonly InvoiceActivityLogger $activityLogger,
        private readonly FinancialDocumentGenerator $documents,
        private readonly FinancialDocumentArchiver $archiver,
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

            $issueDate = $locked->issue_date ?? now()->startOfDay();

            if (! IssueDateWindow::contains($issueDate)) {
                throw CreditNoteNotIssuable::for($locked, IssueDateWindow::requirement());
            }

            $number = $this->numberGenerator->allocate(FinancialDocumentType::CreditNote, (int) $issueDate->format('Y'));

            $locked->update([
                'credit_note_number' => $number,
                'status' => CreditNoteStatus::Issued,
                'issue_date' => $issueDate,
                'issued_at' => now(),
                ...$this->draftService->snapshot($invoice),
            ]);

            $locked->load('items', 'invoice');

            try {
                $pdf = $this->documents->creditNote($locked);
            } catch (Throwable $exception) {
                report($exception);

                Log::error('Credit note PDF generation failed', [
                    'credit_note_id' => $locked->id,
                    'credit_note_number' => $number,
                    'invoice_id' => $invoice->id,
                    'user_id' => $actor->id,
                    'exception' => $exception,
                ]);

                throw CreditNoteNotIssuable::for($locked, 'le document PDF n’a pas pu être généré.');
            }

            $this->archiver->queue($locked, $pdf, 'credit-notes', "{$number}.pdf");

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
