<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\CreditNoteApplicationReversal;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read CreditNoteApplicationReversal $resource
 */
class CreditNoteApplicationReversalResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $reversal = $this->resource;

        return [
            'id' => $reversal->id,
            'amount' => $reversal->amount,
            'reason' => $reversal->reason,
            'reversed_at' => $reversal->reversed_at,
        ];
    }
}
