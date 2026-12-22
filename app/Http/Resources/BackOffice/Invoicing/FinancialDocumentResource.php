<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\FinancialDocument;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read FinancialDocument $resource
 */
class FinancialDocumentResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $document = $this->resource;

        return [
            'id' => $document->id,
            'status' => $document->status,
            'error' => $document->error,
            'can_retry' => $document->can_retry,
        ];
    }
}
