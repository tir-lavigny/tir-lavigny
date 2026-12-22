<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Data\InvoiceLineData;
use App\Domains\Invoicing\Exceptions\BillingCustomerClosed;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoiceItem;

class InvoiceDraftService
{
    public function __construct(
        private readonly InvoiceTotals $totals,
    ) {}

    public function openBillingCustomer(int $id): BillingCustomer
    {
        $billingCustomer = BillingCustomer::query()->whereKey($id)->firstOrFail();

        if ($billingCustomer->isClosed()) {
            throw BillingCustomerClosed::cannotInvoice($billingCustomer);
        }

        return $billingCustomer;
    }

    /**
     * @param  array<int, InvoiceLineData>  $lines
     * @return array{
     *     lines: array<int, array<string, mixed>>,
     *     subtotal_cents: int,
     *     discounts_cents: int,
     *     total_cents: int
     * }
     */
    public function prepareItems(array $lines): array
    {
        return $this->totals->calculate(array_map(fn (InvoiceLineData $line): array => [
            'type' => $line->type,
            'description' => $line->description,
            'quantity' => $line->quantity,
            'unit_price_cents' => $line->unitPriceCents,
            'product_id' => $line->productId,
            'metadata' => $line->metadata,
        ], $lines));
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function createItems(Invoice $invoice, array $lines): void
    {
        foreach ($lines as $line) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'product_id' => $line['product_id'],
                'type' => $line['type'],
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price_cents' => $line['unit_price_cents'],
                'total_cents' => $line['total_cents'],
                'position' => $line['position'],
                'metadata' => $line['metadata'],
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public function replaceItems(Invoice $invoice, array $lines): void
    {
        $invoice->items()->delete();

        $this->createItems($invoice, $lines);
    }

    /**
     * @return array<string, mixed>
     */
    public function recipientSnapshot(BillingCustomer $billingCustomer): array
    {
        return [
            'recipient_name' => $billingCustomer->displayName(),
            'recipient_address' => $billingCustomer->address,
            'recipient_postal_code' => $billingCustomer->postal_code,
            'recipient_city' => $billingCustomer->city,
            'recipient_country' => $billingCustomer->country,
            'recipient_email' => $billingCustomer->email,
        ];
    }
}
