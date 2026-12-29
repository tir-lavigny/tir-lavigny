<?php

namespace App\Domains\Invoicing\Support;

use Illuminate\Support\Str;
use Normalizer;

/**
 * The payment part of a QR-bill is printed in Windows-1252, where a letter such as "ć" becomes "?". The letters
 * it lacks are written without their accent, in the QR code too: both must show the same text.
 */
final class QrBillText
{
    private const PRINTABLE_ENCODING = 'Windows-1252';

    public static function printable(string $text): string
    {
        $composed = Normalizer::normalize($text, Normalizer::FORM_C);

        return implode('', array_map(
            fn (string $character): string => self::isPrintable($character) ? $character : Str::ascii($character),
            mb_str_split($composed === false ? $text : $composed),
        ));
    }

    private static function isPrintable(string $character): bool
    {
        $encoded = mb_convert_encoding($character, self::PRINTABLE_ENCODING, 'UTF-8');

        return mb_convert_encoding($encoded, 'UTF-8', self::PRINTABLE_ENCODING) === $character;
    }
}
