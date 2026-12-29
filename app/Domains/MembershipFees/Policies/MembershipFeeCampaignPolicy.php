<?php

namespace App\Domains\MembershipFees\Policies;

use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Models\User;

class MembershipFeeCampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canView($user);
    }

    public function view(User $user, MembershipFeeCampaign $campaign): bool
    {
        return $this->canView($user);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, MembershipFeeCampaign $campaign): bool
    {
        return $campaign->isEditable() && $this->canManage($user);
    }

    public function preview(User $user, MembershipFeeCampaign $campaign): bool
    {
        return $campaign->isEditable() && $this->canManage($user);
    }

    public function validate(User $user, MembershipFeeCampaign $campaign): bool
    {
        return $campaign->isEditable() && $this->canManage($user);
    }

    public function generateInvoices(User $user, MembershipFeeCampaign $campaign): bool
    {
        return $campaign->status === MembershipFeeCampaignStatus::Validated
            && $this->canManage($user);
    }

    public function issueInvoices(User $user, MembershipFeeCampaign $campaign): bool
    {
        return in_array($campaign->status, [
            MembershipFeeCampaignStatus::Invoiced,
            MembershipFeeCampaignStatus::Issued,
        ], true) && ! $campaign->isIssuing() && $user->canAny(['issue invoices', 'manage invoicing']);
    }

    public function reopen(User $user, MembershipFeeCampaign $campaign): bool
    {
        return $campaign->isReopenable() && ! $campaign->isIssuing() && $this->canManage($user);
    }

    public function reinvoiceMember(User $user, MembershipFeeCampaign $campaign): bool
    {
        return ! $campaign->isIssuing() && $this->canManage($user);
    }

    public function manageMembers(User $user, MembershipFeeCampaign $campaign): bool
    {
        return $campaign->isEditable() && $this->canManage($user);
    }

    public function refreshBaseAmounts(User $user, MembershipFeeCampaign $campaign): bool
    {
        return $campaign->isEditable()
            && ! $campaign->invoices()->exists()
            && $this->canManage($user);
    }

    public function delete(User $user, MembershipFeeCampaign $campaign): bool
    {
        return ! $campaign->isIssuing()
            && ! $campaign->invoices()
                ->where('status', '!=', InvoiceStatus::Draft->value)
                ->exists()
            && $this->canManage($user);
    }

    private function canView(User $user): bool
    {
        return $user->canAny(['view invoices', 'manage invoicing', 'manage membership fees']);
    }

    private function canManage(User $user): bool
    {
        return $user->canAny(['manage invoicing', 'manage membership fees']);
    }
}
