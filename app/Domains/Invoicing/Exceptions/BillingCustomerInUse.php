<?php

namespace App\Domains\Invoicing\Exceptions;

use RuntimeException;

class BillingCustomerInUse extends RuntimeException
{
    public static function cannotDelete(): self
    {
        return new self('Impossible de supprimer ce client car il est lié à des factures, à des paiements ou à une campagne de cotisations.');
    }
}
