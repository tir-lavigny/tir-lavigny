<?php

namespace App\Domains\Invoicing\Actions\CreditNotes;

use App\Domains\Invoicing\Enums\CreditNoteReversalStatus;
use App\Domains\Invoicing\Enums\FinancialDocumentType;
use App\Domains\Invoicing\Exceptions\CreditNoteReversalNotIssuable;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Domains\Invoicing\Services\CreditNoteBalanceCalculator;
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

class IssueCreditNoteReversal
{
    public function __construct(
        private readonly DocumentNumberGenerator $numberGenerator,
        private readonly CreditNoteBalanceCalculator $balances,
        private readonly CreditNoteStatusCalculator $statuses,
        private readonly CustomerAccountLedger $ledger,
        private readonly InvoiceActivityLogger $activityLogger,
        private readonly FinancialDocumentGenerator $documents,
        private readonly FinancialDocumentArchiver $archiver,
    ) {}

    public function execute(CreditNoteReversal $reversal, User $actor): CreditNoteReversal
    {
        $issued = DB::transaction(function () use ($reversal, $actor): CreditNoteReversal {
            $locked = CreditNoteReversal::query()->lockForUpdate()->findOrFail($reversal->id);
            $creditNote = CreditNote::query()->lockForUpdate()->findOrFail($locked->credit_note_id);

            if (! $locked->isDraft()) {
                throw CreditNoteReversalNotIssuable::for($locked, 'il n’est plus un brouillon.');
            }

            if (! $locked->items()->exists()) {
                throw CreditNoteReversalNotIssuable::for($locked, 'il ne contient aucune ligne.');
            }

            if ($this->balances->appliedCents($creditNote) > 0) {
                throw CreditNoteReversalNotIssuable::for($locked, 'les imputations de l’avoir doivent d’abord être annulées.');
            }

            if ($locked->total_cents > $this->balances->availableCents($creditNote)) {
                throw CreditNoteReversalNotIssuable::for($locked, 'le montant de l’annulation dépasse le crédit disponible.');
            }

            $issueDate = $locked->issue_date ?? now()->startOfDay();

            if (! IssueDateWindow::contains($issueDate)) {
                throw CreditNoteReversalNotIssuable::for($locked, IssueDateWindow::requirement());
            }

            $number = $this->numberGenerator->allocate(FinancialDocumentType::CreditNoteReversal, (int) $issueDate->format('Y'));

            $locked->update([
                'credit_note_reversal_number' => $number,
                'status' => CreditNoteReversalStatus::Issued,
                'issue_date' => $issueDate,
                'issued_at' => now(),
            ]);

            $locked->load('items', 'creditNote');

            try {
                $pdf = $this->documents->creditNoteReversal($locked);
            } catch (Throwable $exception) {
                report($exception);

                Log::error('Credit note reversal PDF generation failed', [
                    'credit_note_reversal_id' => $locked->id,
                    'credit_note_reversal_number' => $number,
                    'credit_note_id' => $creditNote->id,
                    'user_id' => $actor->id,
                    'exception' => $exception,
                ]);

                throw CreditNoteReversalNotIssuable::for($locked, 'le document PDF n’a pas pu être généré.');
            }

            $this->archiver->queue($locked, $pdf, 'credit-note-reversals', "{$number}.pdf");

            $this->ledger->recordCreditNoteReversed($locked, $actor);
            $this->statuses->refresh($creditNote);
            $this->activityLogger->record($creditNote->invoice, 'credit_note.reversal_issued', $actor, metadata: [
                'credit_note_id' => $creditNote->id,
                'credit_note_reversal_id' => $locked->id,
                'credit_note_reversal_number' => $number,
            ]);

            return $locked;
        });

        $issued->load('items', 'document');

        return $issued;
    }
}
