<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\Invoice;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * An invoice mentioned on the page of another document.
 *
 * @property-read Invoice $resource
 */
class InvoiceReferenceResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $invoice = $this->resource;

        return [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status,
            'recipient_name' => $invoice->recipient_name,
            'total' => $invoice->total,
        ];
    }
}
