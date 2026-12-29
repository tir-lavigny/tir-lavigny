<?php

namespace App\Http\Resources\BackOffice\MembershipFees;

use App\Domains\MembershipFees\Models\MembershipFeeCampaignActivityLog;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Http\Resources\BackOffice\MemberReferenceResource;
use App\Http\Resources\BackOffice\PageResource;
use App\Http\Resources\BackOffice\UserReferenceResource;
use Illuminate\Http\Request;

/**
 * @property-read MembershipFeeCampaignActivityLog $resource
 */
class MembershipFeeCampaignActivityLogResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $log = $this->resource;

        return [
            'id' => $log->id,
            'action' => $log->action,
            'action_label' => $log->action_label,
            'metadata' => $log->metadata,
            'created_at' => $log->created_at,
            'user' => UserReferenceResource::make($this->whenLoaded('user')),
            'member' => $this->whenLoaded('campaignMember', fn (MembershipFeeCampaignMember $campaignMember): MemberReferenceResource => MemberReferenceResource::make($campaignMember->member)),
        ];
    }
}
