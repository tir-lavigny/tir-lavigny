<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read CreditNoteReversal $resource
 */
class CreditNoteReversalResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $reversal = $this->resource;

        return [
            'id' => $reversal->id,
            'credit_note_reversal_number' => $reversal->credit_note_reversal_number,
            'status' => $reversal->status,
            'reason' => $reversal->reason,
            'total' => $reversal->total,
            'document' => FinancialDocumentResource::make($this->whenLoaded('document')),
        ];
    }
}
