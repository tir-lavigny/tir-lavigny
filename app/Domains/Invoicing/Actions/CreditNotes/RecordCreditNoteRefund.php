<?php

namespace App\Domains\Invoicing\Actions\CreditNotes;

use App\Domains\Invoicing\Exceptions\CreditNoteNotApplicable;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteRefund;
use App\Domains\Invoicing\Services\CreditNoteBalanceCalculator;
use App\Domains\Invoicing\Services\CreditNoteStatusCalculator;
use App\Domains\Invoicing\Services\CustomerAccountLedger;
use App\Domains\Invoicing\Services\InvoiceActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RecordCreditNoteRefund
{
    public function __construct(
        private readonly CreditNoteBalanceCalculator $balances,
        private readonly CreditNoteStatusCalculator $statuses,
        private readonly CustomerAccountLedger $ledger,
        private readonly InvoiceActivityLogger $activityLogger,
    ) {}

    /**
     * Submitting the same idempotency key twice returns the refund recorded the first time.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(CreditNote $creditNote, array $data, User $actor): CreditNoteRefund
    {
        return DB::transaction(function () use ($creditNote, $data, $actor): CreditNoteRefund {
            $locked = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);
            $amountCents = (int) $data['amount_cents'];
            $existing = $this->existingRefund($data['idempotency_key'] ?? null);

            if ($existing !== null) {
                if (! $this->isSameRefund($existing, $locked, $data)) {
                    throw CreditNoteNotApplicable::for($locked, 'ce formulaire a déjà servi à enregistrer un autre remboursement. Rechargez la page.');
                }

                return $existing;
            }

            if ($amountCents <= 0 || $amountCents > $this->balances->availableCents($locked)) {
                throw CreditNoteNotApplicable::for($locked, 'le remboursement dépasse le crédit disponible.');
            }

            $refund = CreditNoteRefund::create([
                'credit_note_id' => $locked->id,
                'amount_cents' => $amountCents,
                'refund_date' => $data['refund_date'],
                'payment_method' => $data['payment_method'],
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'created_by' => $actor->id,
            ]);

            $this->ledger->recordCreditNoteRefunded($refund, $actor);
            $this->statuses->refresh($locked);
            $this->activityLogger->record($locked->invoice, 'credit_note.refunded', $actor, metadata: [
                'credit_note_id' => $locked->id,
                'refund_id' => $refund->id,
                'amount_cents' => $amountCents,
            ]);

            return $refund;
        });
    }

    private function existingRefund(?string $idempotencyKey): ?CreditNoteRefund
    {
        return $idempotencyKey === null
            ? null
            : CreditNoteRefund::query()->where('idempotency_key', $idempotencyKey)->first();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function isSameRefund(CreditNoteRefund $refund, CreditNote $creditNote, array $data): bool
    {
        return $refund->credit_note_id === $creditNote->id
            && $refund->amount_cents === (int) $data['amount_cents']
            && $refund->refund_date->isSameDay($data['refund_date'])
            && $refund->payment_method->value === $data['payment_method'];
    }
}
