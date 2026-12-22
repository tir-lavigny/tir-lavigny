<?php

namespace App\Http\Resources\BackOffice\MembershipFees;

use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read MembershipFeeCampaign $resource
 */
class MembershipFeeCampaignResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $campaign = $this->resource;

        return [
            'id' => $campaign->id,
            'year' => $campaign->year,
            'name' => $campaign->name,
            'issue_date' => $campaign->issue_date->toDateString(),
            'due_date' => $campaign->due_date->toDateString(),
            'status' => $campaign->status,
            'members_count' => $this->whenCounted('members'),
            'draft_invoices_count' => $this->whenHas('draft_invoices_count'),
            'non_draft_invoices_count' => $this->whenHas('non_draft_invoices_count'),
        ];
    }
}
