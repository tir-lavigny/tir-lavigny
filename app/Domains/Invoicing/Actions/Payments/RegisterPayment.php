<?php

namespace App\Domains\Invoicing\Actions\Payments;

use App\Domains\Invoicing\Enums\Currency;
use App\Domains\Invoicing\Enums\PaymentMethod;
use App\Domains\Invoicing\Exceptions\PaymentException;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegisterPayment
{
    public function __construct(
        private readonly AllocatePayment $allocatePayment,
    ) {}

    /**
     * The invoice is locked before any plain read, so that {@see AllocatePayment} checks its balance
     * against a snapshot taken after concurrent payments have been committed.
     *
     * Submitting the same idempotency key twice returns the payment registered the first time, provided it
     * still is what was submitted. Otherwise nothing would be saved while the user is told it was.
     *
     * @param  array{
     *     amount_cents: int,
     *     method: string,
     *     payment_date: string,
     *     reference?: string|null,
     *     notes?: string|null,
     *     idempotency_key: string
     * }  $data
     */
    public function execute(array $data, User $actor, ?Invoice $allocateTo = null): Payment
    {
        return DB::transaction(function () use ($data, $actor, $allocateTo): Payment {
            if ($data['amount_cents'] <= 0) {
                throw PaymentException::invalidAmount();
            }

            if ($allocateTo !== null) {
                Invoice::query()->lockForUpdate()->findOrFail($allocateTo->id);
            }

            $payment = Payment::query()->firstOrCreate(
                ['idempotency_key' => $data['idempotency_key']],
                [
                    'amount_cents' => $data['amount_cents'],
                    'currency' => Currency::CHF,
                    'method' => PaymentMethod::from((string) $data['method']),
                    'payment_date' => $data['payment_date'],
                    'reference' => $data['reference'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $actor->id,
                    'voided_at' => null,
                    'voided_by' => null,
                    'void_reason' => null,
                ],
            );

            if (! $payment->wasRecentlyCreated) {
                $this->assertSameSubmission($payment, $data, $allocateTo);
            } elseif ($allocateTo !== null) {
                $this->allocatePayment->execute($payment, $allocateTo, $payment->amount_cents, $actor);
            }

            return $payment->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertSameSubmission(Payment $payment, array $data, ?Invoice $allocateTo): void
    {
        if ($payment->isVoided()) {
            throw PaymentException::paymentVoided();
        }

        $isSamePayment = $payment->amount_cents === $data['amount_cents']
            && $payment->method === PaymentMethod::from((string) $data['method'])
            && $payment->payment_date?->isSameDay($data['payment_date'])
            && $payment->reference === ($data['reference'] ?? null)
            && $payment->notes === ($data['notes'] ?? null);

        $isSameAllocation = $allocateTo === null
            || $payment->allocations()->whereNull('reversed_at')->where('invoice_id', $allocateTo->id)->exists();

        if (! $isSamePayment || ! $isSameAllocation) {
            throw PaymentException::idempotencyConflict();
        }
    }
}
