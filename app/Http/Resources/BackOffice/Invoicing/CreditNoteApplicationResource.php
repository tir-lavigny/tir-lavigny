<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteApplication;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read CreditNoteApplication $resource
 */
class CreditNoteApplicationResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $application = $this->resource;

        return [
            'id' => $application->id,
            'credit_note_id' => $application->credit_note_id,
            'invoice_id' => $application->invoice_id,
            'amount' => $application->amount,
            'applied_at' => $application->applied_at,
            'credit_note_number' => $this->whenLoaded('creditNote', fn (CreditNote $creditNote): ?string => $creditNote->credit_note_number),
            'invoice' => InvoiceReferenceResource::make($this->whenLoaded('invoice')),
            'reversals' => CreditNoteApplicationReversalResource::collection($this->whenLoaded('reversals')),
        ];
    }
}
