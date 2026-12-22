<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\InvoicePayment;
use App\Http\Resources\BackOffice\PageResource;
use App\Http\Resources\BackOffice\UserReferenceResource;
use Illuminate\Http\Request;

/**
 * @property-read InvoicePayment $resource
 */
class PaymentAllocationResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $allocation = $this->resource;

        return [
            'id' => $allocation->id,
            'amount' => $allocation->amount,
            'created_at' => $allocation->created_at,
            'reversed_at' => $allocation->reversed_at,
            'reversal_reason' => $allocation->reversal_reason,
            'reverser' => UserReferenceResource::make($this->whenLoaded('reverser')),
            'invoice' => InvoiceReferenceResource::make($this->whenLoaded('invoice')),
            'payment' => PaymentResource::make($this->whenLoaded('payment')),
        ];
    }
}
