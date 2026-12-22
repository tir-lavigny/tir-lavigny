<?php

namespace App\Domains\Invoicing\Actions\Customers;

use App\Domains\Invoicing\Exceptions\CannotInvoiceAnonymizedMember;
use App\Domains\Invoicing\Models\BillingCustomer;
use Illuminate\Support\Facades\DB;

class UpdateBillingCustomer
{
    public function __construct(
        private readonly SyncMemberBillingCustomer $syncMemberBillingCustomer,
    ) {}

    /**
     * The details come from the member while the synchronisation is on. They are kept as they were
     * entered when the member is archived or anonymised, and a closed customer never syncs again.
     *
     * @param  array<string, mixed>  $data
     */
    public function execute(BillingCustomer $billingCustomer, array $data): BillingCustomer
    {
        if ($billingCustomer->isClosed()) {
            $data['sync_with_member'] = false;
        }

        return DB::transaction(function () use ($billingCustomer, $data): BillingCustomer {
            $billingCustomer->update($data);
            $billingCustomer->refresh();

            $member = $billingCustomer->sync_with_member ? $billingCustomer->member : null;

            if ($member === null) {
                return $billingCustomer;
            }

            try {
                return $this->syncMemberBillingCustomer->execute($member);
            } catch (CannotInvoiceAnonymizedMember) {
                return $billingCustomer;
            }
        });
    }
}
