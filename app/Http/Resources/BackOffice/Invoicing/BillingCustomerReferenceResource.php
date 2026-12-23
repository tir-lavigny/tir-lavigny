<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\BillingCustomer;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * A customer mentioned on the page of a payment.
 *
 * @property-read BillingCustomer $resource
 */
class BillingCustomerReferenceResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $customer = $this->resource;

        return [
            'id' => $customer->id,
            'name' => $customer->displayName(),
        ];
    }
}
