<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\CreditNoteItem;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read CreditNoteItem $resource
 */
class CreditNoteItemResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $item = $this->resource;

        return [
            'id' => $item->id,
            'invoice_item_id' => $item->invoice_item_id,
            'description' => $item->description,
            'quantity' => $item->quantity,
            'unit_price' => $item->unit_price,
            'total' => $item->total,
        ];
    }
}
