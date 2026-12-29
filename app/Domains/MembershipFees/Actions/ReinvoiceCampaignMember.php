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

class ReinvoiceCampaignMember
{
    public function __construct(
        private readonly MembershipFeeCampaignActivityLogger $activityLogger,
    ) {}

    /**
     * Releases a member whose invoice was cancelled, so that a new invoice can be generated for them.
     */
    public function execute(MembershipFeeCampaignMember $campaignMember, User $actor): MembershipFeeCampaignMember
    {
        return DB::transaction(function () use ($campaignMember, $actor): MembershipFeeCampaignMember {
            // Campaign first, as in the actions covering all its members: the reverse order would deadlock.
            $campaign = MembershipFeeCampaign::query()->lockForUpdate()->findOrFail($campaignMember->membership_fee_campaign_id);
            $locked = MembershipFeeCampaignMember::query()->lockForUpdate()->findOrFail($campaignMember->id);

            if ($campaign->isIssuing()) {
                throw MembershipFeeException::campaignIsIssuing();
            }

            if (! $locked->invoice?->isCancelled()) {
                throw MembershipFeeException::memberInvoiceNotCancelled();
            }

            $cancelledInvoice = $locked->invoice;

            $locked->update([
                'invoice_id' => null,
                'status' => CampaignMemberStatus::Pending,
                'validated_by' => null,
                'validated_at' => null,
            ]);

            $campaign->update(['status' => MembershipFeeCampaignStatus::Preview]);

            $this->activityLogger->record($campaign, 'campaign_member.reinvoiced', $actor, $locked, metadata: [
                'cancelled_invoice_id' => $cancelledInvoice->id,
                'cancelled_invoice_number' => $cancelledInvoice->invoice_number,
            ]);

            return $locked->refresh();
        });
    }
}
