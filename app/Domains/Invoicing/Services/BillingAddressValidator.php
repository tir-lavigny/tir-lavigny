<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Models\BillingCustomer;
use Symfony\Component\Intl\Countries;

/**
 * Checks a billing address against the limits of the Swiss QR-bill, so that an address that cannot be
 * printed is reported clearly instead of failing while the PDF is generated.
 */
class BillingAddressValidator
{
    public const NAME_MAX_LENGTH = 70;

    public const ADDRESS_MAX_LENGTH = 70;

    public const POSTAL_CODE_MAX_LENGTH = 16;

    public const CITY_MAX_LENGTH = 35;

    /**
     * @return array<int, string>
     */
    public function errors(BillingCustomer $billingCustomer): array
    {
        return array_values(array_filter([
            $this->textError(
                $billingCustomer->displayName(),
                self::NAME_MAX_LENGTH,
                'Le nom de facturation est manquant.',
                'Le nom de facturation dépasse',
            ),
            $this->textError(
                $billingCustomer->address,
                self::ADDRESS_MAX_LENGTH,
                'L’adresse de facturation est manquante.',
                'L’adresse de facturation dépasse',
            ),
            $this->textError(
                $billingCustomer->postal_code,
                self::POSTAL_CODE_MAX_LENGTH,
                'Le code postal de facturation est manquant.',
                'Le code postal de facturation dépasse',
            ),
            $this->textError(
                $billingCustomer->city,
                self::CITY_MAX_LENGTH,
                'La localité de facturation est manquante.',
                'La localité de facturation dépasse',
            ),
            blank($billingCustomer->country) || ! Countries::exists($billingCustomer->country)
                ? 'Le pays de facturation est manquant ou n’est pas reconnu.'
                : null,
        ]));
    }

    private function textError(?string $value, int $maxLength, string $missing, string $tooLong): ?string
    {
        if (blank($value)) {
            return $missing;
        }

        return mb_strlen($value) > $maxLength ? "{$tooLong} {$maxLength} caractères." : null;
    }
}
