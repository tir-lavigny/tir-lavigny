<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\InvoicingSettings;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read InvoicingSettings $resource
 */
class InvoicingSettingsResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $settings = $this->resource;

        return [
            'creditor_name' => $settings->creditor_name,
            'creditor_address' => $settings->creditor_address,
            'creditor_postal_code' => $settings->creditor_postal_code,
            'creditor_city' => $settings->creditor_city,
            'creditor_country' => $settings->creditor_country,
            'creditor_iban' => $settings->creditor_iban,
            'reply_to_email' => $settings->reply_to_email,
            'envelope_window' => $settings->envelope_window,
        ];
    }
}
