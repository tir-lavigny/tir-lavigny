<?php

namespace App\Domains\Invoicing\Data;

use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Enums\InvoiceType;
use App\Domains\Invoicing\Models\BillingCustomer;
use Carbon\CarbonImmutable;

/**
 * What the invoices of several customers have in common.
 */
final readonly class InvoiceTemplateData
{
    /**
     * @param  array<int, InvoiceLineData>  $lines
     * @param  InvoiceDeliveryMethod|null  $deliveryMethod  Null sends each invoice the way its customer prefers.
     */
    public function __construct(
        public CarbonImmutable $dueDate,
        public array $lines,
        public ?CarbonImmutable $issueDate = null,
        public ?InvoiceType $type = null,
        public ?string $subject = null,
        public ?InvoiceDeliveryMethod $deliveryMethod = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data  Validated form input, with the prices in francs.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            dueDate: CarbonImmutable::parse((string) $data['due_date'])->startOfDay(),
            lines: array_map(InvoiceLineData::fromArray(...), array_values($data['items'])),
            issueDate: isset($data['issue_date']) ? CarbonImmutable::parse((string) $data['issue_date'])->startOfDay() : null,
            type: isset($data['type']) ? InvoiceType::from((string) $data['type']) : null,
            subject: $data['subject'] ?? null,
            deliveryMethod: isset($data['delivery_method']) ? InvoiceDeliveryMethod::from((string) $data['delivery_method']) : null,
        );
    }

    public function deliveryMethodFor(BillingCustomer $billingCustomer): InvoiceDeliveryMethod
    {
        return $this->deliveryMethod ?? $billingCustomer->usualDeliveryMethod();
    }

    public function for(BillingCustomer $billingCustomer): InvoiceData
    {
        return new InvoiceData(
            billingCustomerId: $billingCustomer->id,
            deliveryMethod: $this->deliveryMethodFor($billingCustomer),
            dueDate: $this->dueDate,
            lines: $this->lines,
            issueDate: $this->issueDate,
            type: $this->type,
            subject: $this->subject,
        );
    }
}
