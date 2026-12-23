<?php

namespace App\Domains\Invoicing\Actions\Payments;

use App\Domains\Invoicing\Data\PaymentData;
use App\Domains\Invoicing\Enums\Currency;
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
     * A payment registered from an invoice belongs to the customer of that invoice.
     */
    public function execute(PaymentData $data, string $idempotencyKey, User $actor, ?Invoice $allocateTo = null): Payment
    {
        return DB::transaction(function () use ($data, $idempotencyKey, $actor, $allocateTo): Payment {
            if ($data->amountCents <= 0) {
                throw PaymentException::invalidAmount();
            }

            if ($allocateTo !== null) {
                Invoice::query()->lockForUpdate()->findOrFail($allocateTo->id);
            }

            $customerId = $allocateTo === null ? $data->billingCustomerId : $allocateTo->billing_customer_id;
            $payment = Payment::query()->firstOrCreate(
                ['idempotency_key' => $idempotencyKey],
                [
                    'billing_customer_id' => $customerId,
                    'amount_cents' => $data->amountCents,
                    'currency' => Currency::CHF,
                    'method' => $data->method,
                    'payment_date' => $data->paymentDate,
                    'reference' => $data->reference,
                    'notes' => $data->notes,
                    'created_by' => $actor->id,
                    'voided_at' => null,
                    'voided_by' => null,
                    'void_reason' => null,
                ],
            );

            if (! $payment->wasRecentlyCreated) {
                $this->assertSameSubmission($payment, $data, $customerId, $allocateTo);
            } elseif ($allocateTo !== null) {
                $this->allocatePayment->execute($payment, $allocateTo, $payment->amount_cents, $actor);
            }

            return $payment->refresh();
        });
    }

    private function assertSameSubmission(Payment $payment, PaymentData $data, ?int $customerId, ?Invoice $allocateTo): void
    {
        if ($payment->isVoided()) {
            throw PaymentException::paymentVoided();
        }

        $isSamePayment = $payment->amount_cents === $data->amountCents
            && $payment->billing_customer_id === $customerId
            && $payment->method === $data->method
            && $payment->payment_date?->isSameDay($data->paymentDate)
            && $payment->reference === $data->reference
            && $payment->notes === $data->notes;

        $isSameAllocation = $allocateTo === null
            || $payment->allocations()->whereNull('reversed_at')->where('invoice_id', $allocateTo->id)->exists();

        if (! $isSamePayment || ! $isSameAllocation) {
            throw PaymentException::idempotencyConflict();
        }
    }
}
