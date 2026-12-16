<?php

namespace App\Domains\Invoicing\Exceptions;

use RuntimeException;

class CannotInvoiceAnonymizedMember extends RuntimeException
{
    public static function forMember(int $memberId): self
    {
        return new self("Le membre #{$memberId} est anonymisé et ne peut pas être facturé.");
    }
}
