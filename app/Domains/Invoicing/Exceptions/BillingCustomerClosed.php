<?php

namespace App\Domains\Invoicing\Exceptions;

use App\Domains\Invoicing\Models\BillingCustomer;
use RuntimeException;

class BillingCustomerClosed extends RuntimeException
{
    public static function cannotInvoice(BillingCustomer $billingCustomer): self
    {
        return new self("Le client de facturation #{$billingCustomer->id} est clôturé et ne peut plus être facturé.");
    }
}
