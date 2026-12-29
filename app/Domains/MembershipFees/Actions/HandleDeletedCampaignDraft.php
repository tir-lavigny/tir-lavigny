<?php

namespace App\Domains\MembershipFees\Actions;

use App\Domains\Invoicing\Models\Invoice;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Services\MembershipFeeCampaignActivityLogger;
use App\Models\User;

class HandleDeletedCampaignDraft
{
    public function __construct(
        private readonly MembershipFeeCampaignActivityLogger $activityLogger,
    ) {}

    /**
     * The member of a deleted draft can be invoiced again, unless they have left the campaign.
     */
    public function execute(MembershipFeeCampaign $campaign, Invoice $invoice, User $actor): void
    {
        if ($campaign->status === MembershipFeeCampaignStatus::Invoiced && $campaign->hasUninvoicedMembers()) {
            $campaign->update(['status' => MembershipFeeCampaignStatus::Validated]);
        }

        $this->activityLogger->record($campaign, 'campaign.invoice_draft_deleted', $actor, metadata: [
            'invoice_id' => $invoice->id,
        ]);
    }
}
