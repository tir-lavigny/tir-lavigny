<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\CreditNote;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read CreditNote $resource
 */
class CreditNoteResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $creditNote = $this->resource;

        return [
            'id' => $creditNote->id,
            'invoice_id' => $creditNote->invoice_id,
            'credit_note_number' => $creditNote->credit_note_number,
            'status' => $creditNote->status,
            'reason' => $creditNote->reason,
            'issue_date' => $creditNote->issue_date?->toDateString(),
            'issued_at' => $creditNote->issued_at,
            'total' => $creditNote->total,
            'recipient_name' => $creditNote->recipient_name,
            'recipient_address' => $creditNote->recipient_address,
            'recipient_postal_code' => $creditNote->recipient_postal_code,
            'recipient_city' => $creditNote->recipient_city,
            'recipient_country' => $creditNote->recipient_country,
            'invoice' => InvoiceReferenceResource::make($this->whenLoaded('invoice')),
            'items' => CreditNoteItemResource::collection($this->whenLoaded('items')),
            'applications' => CreditNoteApplicationResource::collection($this->whenLoaded('applications')),
            'refunds' => CreditNoteRefundResource::collection($this->whenLoaded('refunds')),
            'reversals' => CreditNoteReversalResource::collection($this->whenLoaded('reversals')),
            'document' => FinancialDocumentResource::make($this->whenLoaded('document')),
        ];
    }
}
