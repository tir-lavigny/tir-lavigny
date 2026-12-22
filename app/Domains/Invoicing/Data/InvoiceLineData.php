<?php

namespace App\Domains\Invoicing\Data;

use App\Domains\Invoicing\Enums\InvoiceItemType;
use App\Support\Money;

final readonly class InvoiceLineData
{
    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function __construct(
        public InvoiceItemType $type,
        public string $description,
        public string $quantity,
        public int $unitPriceCents,
        public ?int $productId = null,
        public ?array $metadata = null,
    ) {}

    /**
     * @param  array<string, mixed>  $line  Validated form input, with the price in francs.
     */
    public static function fromArray(array $line): self
    {
        return new self(
            type: InvoiceItemType::from((string) $line['type']),
            description: (string) $line['description'],
            quantity: (string) $line['quantity'],
            unitPriceCents: Money::toCents($line['unit_price']) ?? 0,
            productId: isset($line['product_id']) ? (int) $line['product_id'] : null,
            metadata: $line['metadata'] ?? null,
        );
    }
}
