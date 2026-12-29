<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\InvoiceActivityLog;
use App\Http\Resources\BackOffice\PageResource;
use App\Http\Resources\BackOffice\UserReferenceResource;
use Illuminate\Http\Request;

/**
 * @property-read InvoiceActivityLog $resource
 */
class InvoiceActivityLogResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $log = $this->resource;

        return [
            'id' => $log->id,
            'action' => $log->action,
            'action_label' => $log->action_label,
            'created_at' => $log->created_at,
            'user' => UserReferenceResource::make($this->whenLoaded('user')),
        ];
    }
}
