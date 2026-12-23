<?php

namespace App\Domains\Invoicing\Services;

use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;

class CreditorAddressFactory
{
    /**
     * The street is optional on a QR-bill, unlike the postal code and the city.
     */
    public function make(string $name, ?string $street, string $postalCode, string $city, string $country): StructuredAddress
    {
        if (blank($street)) {
            return StructuredAddress::createWithoutStreet($name, $postalCode, $city, $country);
        }

        return StructuredAddress::createWithStreet($name, $street, null, $postalCode, $city, $country);
    }
}
