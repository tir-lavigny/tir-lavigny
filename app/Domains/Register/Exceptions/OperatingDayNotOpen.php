<?php

namespace App\Domains\Register\Exceptions;

use App\Domains\Register\Models\OperatingDay;
use RuntimeException;

class OperatingDayNotOpen extends RuntimeException
{
    public static function for(OperatingDay $day): self
    {
        return new self("Operating day #{$day->id} is not open.");
    }
}
