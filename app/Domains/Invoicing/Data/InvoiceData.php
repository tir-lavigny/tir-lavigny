<?php

namespace App\Domains\Invoicing\Data;

use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Enums\InvoiceType;
use Carbon\CarbonImmutable;

final readonly class InvoiceData
{
    /**
     * @param  array<int, InvoiceLineData>  $lines
     * @param  InvoiceType|null  $type  Null keeps the type of an existing draft, and makes a one-off invoice otherwise.
     */
    public function __construct(
        public int $billingCustomerId,
        public InvoiceDeliveryMethod $deliveryMethod,
        public CarbonImmutable $dueDate,
        public array $lines,
        public ?CarbonImmutable $issueDate = null,
        public ?InvoiceType $type = null,
        public ?string $subject = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated form input, with the prices in francs.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            billingCustomerId: (int) $data['billing_customer_id'],
            deliveryMethod: InvoiceDeliveryMethod::from((string) $data['delivery_method']),
            dueDate: CarbonImmutable::parse((string) $data['due_date'])->startOfDay(),
            lines: array_map(InvoiceLineData::fromArray(...), array_values($data['items'])),
            issueDate: isset($data['issue_date']) ? CarbonImmutable::parse((string) $data['issue_date'])->startOfDay() : null,
            type: isset($data['type']) ? InvoiceType::from((string) $data['type']) : null,
            subject: $data['subject'] ?? null,
        );
    }
}
