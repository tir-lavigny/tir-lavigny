<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Actions\Customers\DeleteBillingCustomer;
use App\Domains\Invoicing\Actions\Invoices\DeleteDraftInvoice;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberDataOwnerInterface;

/**
 * Issued invoices and payments are accounting records: the billing customer they refer to is kept as is
 * and closed. Drafts are not, and are deleted.
 */
class InvoicingMemberData implements MemberDataOwnerInterface
{
    public function __construct(
        private readonly DeleteDraftInvoice $deleteDraftInvoice,
        private readonly DeleteBillingCustomer $deleteBillingCustomer,
    ) {}

    public function mustKeepMember(Member $member): bool
    {
        $billingCustomer = $this->billingCustomer($member);

        return $billingCustomer !== null && $this->mustBeKept($billingCustomer);
    }

    public function eraseMemberData(Member $member, User $actor): void
    {
        $billingCustomer = $this->billingCustomer($member);

        if ($billingCustomer === null) {
            return;
        }

        foreach ($billingCustomer->invoices()->where('status', InvoiceStatus::Draft)->get() as $draft) {
            $this->deleteDraftInvoice->execute($draft, $actor);
        }

        if ($this->mustBeKept($billingCustomer)) {
            $billingCustomer->close();

            return;
        }

        $this->deleteBillingCustomer->execute($billingCustomer);
    }

    private function billingCustomer(Member $member): ?BillingCustomer
    {
        return BillingCustomer::query()->where('member_id', $member->id)->first();
    }

    private function mustBeKept(BillingCustomer $billingCustomer): bool
    {
        return $billingCustomer->invoices()->where('status', '!=', InvoiceStatus::Draft)->exists()
            || $billingCustomer->payments()->exists();
    }
}
