<?php

namespace App\Http\Resources\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\BillingCustomer;
use App\Http\Resources\BackOffice\MemberReferenceResource;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read BillingCustomer $resource
 */
class BillingCustomerResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $customer = $this->resource;

        return [
            'id' => $customer->id,
            'name' => $customer->displayName(),
            'type' => $customer->type,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'organization_name' => $customer->organization_name,
            'address' => $customer->address,
            'postal_code' => $customer->postal_code,
            'city' => $customer->city,
            'country' => $customer->country,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'preferred_invoice_delivery' => $customer->preferred_invoice_delivery,
            'member_id' => $customer->member_id,
            'sync_with_member' => $customer->sync_with_member,
            'last_synced_at' => $customer->last_synced_at,
            'closed_at' => $customer->closed_at,
            'member' => MemberReferenceResource::make($this->whenLoaded('member')),
        ];
    }
}
