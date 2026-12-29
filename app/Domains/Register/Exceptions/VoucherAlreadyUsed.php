<?php

namespace App\Domains\Register\Exceptions;

use LogicException;

class VoucherAlreadyUsed extends LogicException
{
    public static function cannotUseAgain(): self
    {
        return new self('Ce bon a déjà été utilisé.');
    }

    public static function cannotUpdate(): self
    {
        return new self('Impossible de modifier ce bon car il a été utilisé.');
    }

    public static function cannotDelete(): self
    {
        return new self('Impossible de supprimer ce bon car il a été utilisé.');
    }
}
