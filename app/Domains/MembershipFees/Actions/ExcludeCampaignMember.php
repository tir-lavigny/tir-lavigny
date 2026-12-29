<?php

namespace App\Domains\MembershipFees\Actions;

use App\Domains\MembershipFees\Enums\CampaignMemberStatus;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Exceptions\MembershipFeeException;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Domains\MembershipFees\Services\MembershipFeeCampaignActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ExcludeCampaignMember
{
    public function __construct(
        private readonly MembershipFeeCampaignActivityLogger $activityLogger,
    ) {}

    public function execute(MembershipFeeCampaignMember $campaignMember, User $actor): MembershipFeeCampaignMember
    {
        return DB::transaction(function () use ($campaignMember, $actor): MembershipFeeCampaignMember {
            // Campaign first, as in the actions covering all its members: the reverse order would deadlock.
            $campaign = MembershipFeeCampaign::query()->lockForUpdate()->findOrFail($campaignMember->membership_fee_campaign_id);
            $locked = MembershipFeeCampaignMember::query()->lockForUpdate()->findOrFail($campaignMember->id);

            if (! $campaign->isEditable() || $locked->invoice_id !== null) {
                throw MembershipFeeException::campaignMemberNotEditable();
            }

            if ($locked->status === CampaignMemberStatus::Excluded) {
                return $locked->refresh();
            }

            $locked->update([
                'status' => CampaignMemberStatus::Excluded,
                'validated_by' => null,
                'validated_at' => null,
            ]);

            if ($campaign->status === MembershipFeeCampaignStatus::Validated) {
                $campaign->update(['status' => MembershipFeeCampaignStatus::Preview]);
            }

            $this->activityLogger->record($campaign, 'campaign_member.excluded', $actor, $locked);

            return $locked->refresh();
        });
    }
}
