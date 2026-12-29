<?php

namespace App\Domains\Register\Exceptions;

use LogicException;

class SeasonNotDeletable extends LogicException
{
    public static function hasDays(): self
    {
        return new self('Impossible de supprimer cette saison car elle contient des journées.');
    }

    public static function hasVouchers(): self
    {
        return new self('Impossible de supprimer cette saison car elle contient des bons.');
    }
}
