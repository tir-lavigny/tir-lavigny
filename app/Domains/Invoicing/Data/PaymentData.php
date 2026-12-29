<?php

namespace App\Domains\Invoicing\Data;

use App\Domains\Invoicing\Enums\PaymentMethod;
use Carbon\CarbonImmutable;

/**
 * A payment as entered by the user. The customer is who the unallocated part belongs to, and stays
 * empty while the origin of the money is unknown.
 */
final readonly class PaymentData
{
    public function __construct(
        public int $amountCents,
        public PaymentMethod $method,
        public CarbonImmutable $paymentDate,
        public ?string $reference = null,
        public ?string $notes = null,
        public ?int $billingCustomerId = null,
    ) {}
}
