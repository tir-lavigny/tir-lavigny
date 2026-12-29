<?php

namespace App\Domains\Register\Exceptions;

use LogicException;

class OperatingDayNotDeletable extends LogicException
{
    public static function hasTickets(): self
    {
        return new self('Impossible de supprimer cette journée car elle contient des tickets.');
    }
}
