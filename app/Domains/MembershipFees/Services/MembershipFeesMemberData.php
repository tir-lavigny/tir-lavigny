<?php

namespace App\Domains\MembershipFees\Services;

use App\Domains\Invoicing\Actions\Invoices\DeleteDraftInvoice;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberDataOwnerInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * A campaign line is kept with its issued or cancelled invoice. Without one, it is removed from the campaign.
 */
class MembershipFeesMemberData implements MemberDataOwnerInterface
{
    public function __construct(
        private readonly DeleteDraftInvoice $deleteDraftInvoice,
    ) {}

    public function mustKeepMember(Member $member): bool
    {
        return MembershipFeeCampaignMember::query()
            ->where('member_id', $member->id)
            ->whereHas('invoice', fn (Builder $query) => $query->where('status', '!=', InvoiceStatus::Draft))
            ->exists();
    }

    /**
     * Each campaign is locked before its member and invoice, as in the actions covering all its members.
     */
    public function eraseMemberData(Member $member, User $actor): void
    {
        $campaignMembers = MembershipFeeCampaignMember::query()
            ->where('member_id', $member->id)
            ->orderBy('membership_fee_campaign_id')
            ->get();

        foreach ($campaignMembers as $campaignMember) {
            MembershipFeeCampaign::query()->lockForUpdate()->findOrFail($campaignMember->membership_fee_campaign_id);
            $locked = MembershipFeeCampaignMember::query()->lockForUpdate()->findOrFail($campaignMember->id);
            $invoice = $locked->invoice()->lockForUpdate()->first();

            if ($invoice !== null && ! $invoice->isDraft()) {
                continue;
            }

            $locked->delete();

            if ($invoice !== null) {
                $this->deleteDraftInvoice->execute($invoice, $actor);
            }
        }
    }
}
