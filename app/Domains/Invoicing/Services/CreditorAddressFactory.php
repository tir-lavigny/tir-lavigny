<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Support\QrBillText;
use Sprain\SwissQrBill\DataGroup\Element\StructuredAddress;

class CreditorAddressFactory
{
    /**
     * The street is optional on a QR-bill, unlike the postal code and the city.
     */
    public function make(string $name, ?string $street, string $postalCode, string $city, string $country): StructuredAddress
    {
        $name = QrBillText::printable($name);
        $city = QrBillText::printable($city);

        if (blank($street)) {
            return StructuredAddress::createWithoutStreet($name, $postalCode, $city, $country);
        }

        return StructuredAddress::createWithStreet($name, QrBillText::printable($street), null, $postalCode, $city, $country);
    }
}
