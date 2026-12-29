<?php

namespace App\Domains\Invoicing\Actions\CreditNotes;

use App\Domains\Invoicing\Exceptions\CreditNoteNotApplicable;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteRefund;
use App\Domains\Invoicing\Services\CreditNoteStatusCalculator;
use App\Domains\Invoicing\Services\CustomerAccountLedger;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReverseCreditNoteRefund
{
    public function __construct(
        private readonly CreditNoteStatusCalculator $statuses,
        private readonly CustomerAccountLedger $ledger,
        private readonly InvoiceActivityLogger $activityLogger,
    ) {}

    public function execute(CreditNoteRefund $refund, string $reason, User $actor): CreditNoteRefund
    {
        $reason = trim($reason);

        return DB::transaction(function () use ($refund, $reason, $actor): CreditNoteRefund {
            $creditNote = CreditNote::query()->lockForUpdate()->findOrFail($refund->credit_note_id);
            $locked = CreditNoteRefund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($locked->isReversed()) {
                return $locked;
            }

            if ($reason === '') {
                throw CreditNoteNotApplicable::for($creditNote, 'un motif est obligatoire.');
            }

            $locked->update([
                'reversed_at' => now(),
                'reversed_by' => $actor->id,
                'reversal_reason' => $reason,
            ]);

            $this->ledger->recordCreditNoteRefundReversed($locked, $actor);
            $this->statuses->refresh($creditNote);
            $this->activityLogger->record($creditNote->invoice, 'credit_note.refund_reversed', $actor, metadata: [
                'credit_note_id' => $creditNote->id,
                'refund_id' => $locked->id,
                'amount_cents' => $locked->amount_cents,
                'reason' => $reason,
            ]);

            return $locked->refresh();
        });
    }
}
