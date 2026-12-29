<?php

namespace App\Domains\Invoicing\Support;

use Illuminate\Support\Str;
use Symfony\Component\Intl\Countries;

final class CountryCode
{
    private const LOCALES = ['fr', 'de', 'it', 'en'];

    /** @var array<string, string> */
    private const ALIASES = [
        'angleterre' => 'GB',
        'england' => 'GB',
        'uk' => 'GB',
        'hollande' => 'NL',
        'holland' => 'NL',
        'republique tcheque' => 'CZ',
        'usa' => 'US',
    ];

    /** @var array<string, string>|null */
    private static ?array $codesByName = null;

    /**
     * Returns the ISO 3166-1 alpha-2 code, CH when no country is given, or an empty string when the
     * country is not recognised, so that it is reported instead of being billed as a Swiss address.
     */
    public static function normalize(?string $country): string
    {
        if (blank($country)) {
            return 'CH';
        }

        $name = self::normalizeName($country);

        if (isset(self::ALIASES[$name])) {
            return self::ALIASES[$name];
        }

        $code = strtoupper($name);

        if (strlen($code) === 2 && Countries::exists($code)) {
            return $code;
        }

        return self::codesByName()[$name] ?? '';
    }

    /**
     * @return array<string, string>
     */
    private static function codesByName(): array
    {
        if (self::$codesByName === null) {
            self::$codesByName = [];

            foreach (self::LOCALES as $locale) {
                foreach (Countries::getNames($locale) as $code => $name) {
                    self::$codesByName[self::normalizeName($name)] ??= $code;
                }
            }
        }

        return self::$codesByName;
    }

    private static function normalizeName(string $name): string
    {
        return trim((string) preg_replace('/[^a-z]+/', ' ', Str::lower(Str::ascii($name))));
    }
}
