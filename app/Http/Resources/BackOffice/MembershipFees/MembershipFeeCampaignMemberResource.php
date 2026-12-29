<?php

namespace App\Http\Resources\BackOffice\MembershipFees;

use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Http\Resources\BackOffice\Invoicing\InvoiceReferenceResource;
use App\Http\Resources\BackOffice\MemberReferenceResource;
use App\Http\Resources\BackOffice\PageResource;
use App\Http\Resources\BackOffice\UserReferenceResource;
use Illuminate\Http\Request;

/**
 * @property-read MembershipFeeCampaignMember $resource
 */
class MembershipFeeCampaignMemberResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $campaignMember = $this->resource;

        return [
            'id' => $campaignMember->id,
            'member_id' => $campaignMember->member_id,
            'invoice_id' => $campaignMember->invoice_id,
            'fee_type_name' => $campaignMember->fee_type_name ?? $campaignMember->feeType?->name,
            'base_amount' => $campaignMember->base_amount,
            'discount_amount' => $campaignMember->discount_amount,
            'discount_reason' => $campaignMember->discount_reason,
            'final_amount' => $campaignMember->final_amount,
            'is_full_exemption' => $campaignMember->is_full_exemption,
            'status' => $campaignMember->status,
            'delivery_method' => $campaignMember->delivery_method,
            'member' => MemberReferenceResource::make($this->whenLoaded('member')),
            'invoice' => InvoiceReferenceResource::make($this->whenLoaded('invoice')),
            'validator' => UserReferenceResource::make($this->whenLoaded('validator')),
        ];
    }
}
