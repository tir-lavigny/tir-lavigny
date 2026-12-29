<?php

namespace App\Domains\Invoicing\Actions\CreditNotes;

use App\Domains\Invoicing\Exceptions\CreditNoteReversalNotDraft;
use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DeleteDraftCreditNoteReversal
{
    public function __construct(
        private readonly InvoiceActivityLogger $activityLogger,
    ) {}

    public function execute(CreditNoteReversal $reversal, User $actor): void
    {
        DB::transaction(function () use ($reversal, $actor): void {
            $locked = CreditNoteReversal::query()->lockForUpdate()->findOrFail($reversal->id);

            if (! $locked->isDraft()) {
                throw CreditNoteReversalNotDraft::for($locked);
            }

            $this->activityLogger->record($locked->creditNote->invoice, 'credit_note.reversal_deleted', $actor, metadata: [
                'credit_note_id' => $locked->credit_note_id,
                'credit_note_reversal_id' => $locked->id,
            ]);

            $locked->delete();
        });
    }
}
