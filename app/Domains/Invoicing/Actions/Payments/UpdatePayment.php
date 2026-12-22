<?php

namespace App\Domains\Invoicing\Actions\Payments;

use App\Domains\Invoicing\Data\PaymentData;
use App\Domains\Invoicing\Exceptions\PaymentException;
use App\Domains\Invoicing\Models\Payment;
use Illuminate\Support\Facades\DB;

class UpdatePayment
{
    public function execute(Payment $payment, PaymentData $data): Payment
    {
        return DB::transaction(function () use ($payment, $data): Payment {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->isVoided()) {
                throw PaymentException::paymentNotEditable();
            }

            if ($data->amountCents <= 0) {
                throw PaymentException::invalidAmount();
            }

            $amountChanged = $data->amountCents !== $locked->amount_cents;

            if ($amountChanged && $locked->allocations()->whereNull('reversed_at')->exists()) {
                throw PaymentException::editAmountWithActiveAllocations();
            }

            $locked->update([
                'billing_customer_id' => $data->billingCustomerId,
                'amount_cents' => $data->amountCents,
                'method' => $data->method,
                'payment_date' => $data->paymentDate,
                'reference' => $data->reference,
                'notes' => $data->notes,
            ]);

            return $locked->refresh();
        });
    }
}
