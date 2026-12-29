<?php

namespace App\Domains\MembershipFees\Actions;

use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Exceptions\MembershipFeeException;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Services\MembershipFeeCampaignActivityLogger;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReopenFeeCampaign
{
    public function __construct(
        private readonly MembershipFeeCampaignActivityLogger $activityLogger,
    ) {}

    /**
     * Members already invoiced are left untouched: only new or re-invoiced members are billed afterwards.
     */
    public function execute(MembershipFeeCampaign $campaign, User $actor): MembershipFeeCampaign
    {
        return DB::transaction(function () use ($campaign, $actor): MembershipFeeCampaign {
            $locked = MembershipFeeCampaign::query()->lockForUpdate()->findOrFail($campaign->id);

            if ($locked->isIssuing()) {
                throw MembershipFeeException::campaignIsIssuing();
            }

            if (! $locked->isReopenable()) {
                throw MembershipFeeException::campaignNotReopenable();
            }

            $locked->update(['status' => MembershipFeeCampaignStatus::Preview]);
            $this->activityLogger->record($locked, 'campaign.reopened', $actor);

            return $locked->refresh();
        });
    }
}
