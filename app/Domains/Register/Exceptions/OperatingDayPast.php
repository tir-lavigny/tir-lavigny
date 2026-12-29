<?php

namespace App\Domains\Register\Exceptions;

use App\Domains\Register\Models\OperatingDay;
use RuntimeException;

class OperatingDayPast extends RuntimeException
{
    public static function for(OperatingDay $day): self
    {
        return new self("Operating day #{$day->id} is in the past.");
    }
}
