<?php

namespace App\Domains\Invoicing\Support;

use DateTimeInterface;

/**
 * The issue date selects the annual numbering sequence, so a mistyped year would open a sequence that makes
 * no sense. The previous year stays open to finish its billing, the next one to prepare it.
 */
final class IssueDateWindow
{
    public static function contains(DateTimeInterface $issueDate): bool
    {
        return abs((int) $issueDate->format('Y') - now()->year) <= 1;
    }

    public static function requirement(): string
    {
        $year = now()->year;

        return sprintf('la date d’émission doit être comprise entre le 01.01.%d et le 31.12.%d.', $year - 1, $year + 1);
    }
}
