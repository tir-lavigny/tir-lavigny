<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\CreditNoteRefund;
use App\Http\Resources\BackOffice\PageResource;
use App\Http\Resources\BackOffice\UserReferenceResource;
use Illuminate\Http\Request;

/**
 * @property-read CreditNoteRefund $resource
 */
class CreditNoteRefundResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $refund = $this->resource;

        return [
            'id' => $refund->id,
            'amount' => $refund->amount,
            'refund_date' => $refund->refund_date->toDateString(),
            'payment_method_label' => $refund->payment_method_label,
            'reversed_at' => $refund->reversed_at,
            'reversal_reason' => $refund->reversal_reason,
            'reverser' => UserReferenceResource::make($this->whenLoaded('reverser')),
        ];
    }
}
