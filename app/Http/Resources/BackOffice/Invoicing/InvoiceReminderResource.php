<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\InvoiceReminder;
use App\Http\Resources\BackOffice\PageResource;
use App\Http\Resources\BackOffice\UserReferenceResource;
use Illuminate\Http\Request;

/**
 * @property-read InvoiceReminder $resource
 */
class InvoiceReminderResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $reminder = $this->resource;

        return [
            'id' => $reminder->id,
            'channel' => $reminder->channel,
            'recipient' => $reminder->recipient,
            'outstanding_amount' => $reminder->outstanding_amount,
            'status' => $reminder->status,
            'error' => $reminder->error,
            'processed_at' => $reminder->processed_at,
            'created_at' => $reminder->created_at,
            'processor' => UserReferenceResource::make($this->whenLoaded('processor')),
        ];
    }
}
