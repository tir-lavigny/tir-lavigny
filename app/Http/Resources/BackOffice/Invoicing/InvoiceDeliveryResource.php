<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\InvoiceDelivery;
use App\Http\Resources\BackOffice\PageResource;
use App\Http\Resources\BackOffice\UserReferenceResource;
use Illuminate\Http\Request;

/**
 * @property-read InvoiceDelivery $resource
 */
class InvoiceDeliveryResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $delivery = $this->resource;

        return [
            'id' => $delivery->id,
            'channel' => $delivery->channel,
            'recipient' => $delivery->recipient,
            'status' => $delivery->status,
            'error' => $delivery->error,
            'processed_at' => $delivery->processed_at,
            'created_at' => $delivery->created_at,
            'processor' => UserReferenceResource::make($this->whenLoaded('processor')),
        ];
    }
}
