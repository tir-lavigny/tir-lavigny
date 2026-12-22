<?php

namespace App\Domains\MembershipFees\Actions;

use App\Domains\MembershipFees\Enums\CampaignMemberStatus;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Exceptions\MembershipFeeException;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Domains\MembershipFees\Services\MembershipFeeCampaignActivityLogger;
use App\Domains\MembershipFees\Services\MembershipFeeCampaignMemberValidator;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ValidateCampaignMember
{
    public function __construct(
        private readonly MembershipFeeCampaignMemberValidator $validator,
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
                throw MembershipFeeException::campaignMemberNotEditable();
            }

            $errors = $this->validator->errors($locked);

            if ($errors !== []) {
                throw MembershipFeeException::memberCannotBeInvoiced(implode(' ', $errors));
            }

            if ($locked->status !== CampaignMemberStatus::Validated) {
                $locked->update([
                    'status' => CampaignMemberStatus::Validated,
                    'validated_by' => $actor->id,
                    'validated_at' => now(),
                ]);

                $this->activityLogger->record($campaign, 'campaign_member.validated', $actor, $locked);
            }

            if ($campaign->status === MembershipFeeCampaignStatus::Draft) {
                $campaign->update(['status' => MembershipFeeCampaignStatus::Preview]);
            }

            $this->validateCampaignWhenReady($campaign, $actor);

            return $locked->refresh();
        });
    }

    private function validateCampaignWhenReady(MembershipFeeCampaign $campaign, User $actor): void
    {
        if ($campaign->status === MembershipFeeCampaignStatus::Validated) {
            return;
        }

        if ($campaign->hasPendingMembers() || ! $campaign->includedMembers()->exists()) {
            return;
        }

        $campaign->update(['status' => MembershipFeeCampaignStatus::Validated]);
        $this->activityLogger->record($campaign, 'campaign.validated', $actor);
    }
}
