<?php

namespace App\Domains\Invoicing\Actions\Customers;

use App\Domains\Invoicing\Exceptions\BillingCustomerInUse;
use App\Domains\Invoicing\Models\BillingCustomer;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DeleteBillingCustomer
{
    private const INTEGRITY_CONSTRAINT_VIOLATION = '23000';

    /**
     * The foreign keys decide whether the customer is still used, including by tables of other
     * modules that invoicing does not know about.
     */
    public function execute(BillingCustomer $billingCustomer): void
    {
        try {
            DB::transaction(fn () => $billingCustomer->delete());
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === self::INTEGRITY_CONSTRAINT_VIOLATION) {
                throw BillingCustomerInUse::cannotDelete();
            }

            throw $exception;
        }
    }
}
