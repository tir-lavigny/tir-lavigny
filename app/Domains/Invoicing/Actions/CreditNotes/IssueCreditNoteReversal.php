<?php

namespace App\Domains\Invoicing\Actions\CreditNotes;

use App\Domains\Invoicing\Enums\CreditNoteReversalStatus;
use App\Domains\Invoicing\Exceptions\CreditNoteReversalNotIssuable;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Domains\Invoicing\Services\CreditNoteBalanceCalculator;
use App\Domains\Invoicing\Services\CreditNoteStatusCalculator;
use App\Domains\Invoicing\Services\CustomerAccountLedger;
use App\Domains\Invoicing\Services\DocumentIssuer;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class IssueCreditNoteReversal
{
    public function __construct(
        private readonly DocumentIssuer $issuer,
        private readonly CreditNoteBalanceCalculator $balances,
        private readonly CreditNoteStatusCalculator $statuses,
        private readonly CustomerAccountLedger $ledger,
        private readonly InvoiceActivityLogger $activityLogger,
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

            $number = $this->issuer->issue($locked, $actor, fn (string $number): array => [
                'credit_note_reversal_number' => $number,
                'status' => CreditNoteReversalStatus::Issued,
            ]);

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
