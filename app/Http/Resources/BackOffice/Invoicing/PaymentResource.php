<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\Payment;
use App\Http\Resources\BackOffice\PageResource;
use App\Http\Resources\BackOffice\UserReferenceResource;
use Illuminate\Http\Request;

/**
 * @property-read Payment $resource
 */
class PaymentResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payment = $this->resource;

        return [
            'id' => $payment->id,
            'billing_customer_id' => $payment->billing_customer_id,
            'amount' => $payment->amount,
            'method' => $payment->method,
            'method_label' => $payment->method_label,
            'payment_date' => $payment->payment_date->toDateString(),
            'reference' => $payment->reference,
            'notes' => $payment->notes,
            'voided_at' => $payment->voided_at,
            'void_reason' => $payment->void_reason,
            'allocated_cents' => $this->whenHas('allocated_cents'),
            'unallocated_cents' => $this->whenHas('unallocated_cents'),
            'billing_customer' => BillingCustomerReferenceResource::make($this->whenLoaded('billingCustomer')),
            'creator' => UserReferenceResource::make($this->whenLoaded('creator')),
            'voider' => UserReferenceResource::make($this->whenLoaded('voider')),
            'allocations' => PaymentAllocationResource::collection($this->whenLoaded('allocations')),
        ];
    }
}
