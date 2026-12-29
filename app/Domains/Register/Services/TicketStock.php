<?php

namespace App\Domains\Register\Services;

use App\Domains\Register\Models\Ticket;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Services\StockLedger;

/**
 * Keeps the stock in step with the tickets.
 */
class TicketStock
{
    public function __construct(
        private readonly StockLedger $stockLedger,
    ) {}

    /**
     * A product made of stockable products takes them out of the stock instead of itself.
     */
    public function deduct(Ticket $ticket): void
    {
        $seasonId = $ticket->operatingDay?->season_id;

        foreach ($ticket->ticketItems as $item) {
            $product = $item->product;
            $stockableChildren = $product->childProducts()
                ->where('is_stockable', true)
                ->get();

            if ($stockableChildren->isNotEmpty()) {
                foreach ($stockableChildren as $child) {
                    $this->stockLedger->record(
                        product: $child,
                        location: $ticket->stockLocation,
                        quantity: -$item->quantity * (int) $child->pivot->getAttribute('quantity'),
                        type: StockMovementType::Sale,
                        reference: $ticket,
                        seasonId: $seasonId,
                    );
                }
            } elseif ($product->is_stockable) {
                $this->stockLedger->record(
                    product: $product,
                    location: $ticket->stockLocation,
                    quantity: -$item->quantity,
                    type: StockMovementType::Sale,
                    reference: $ticket,
                    seasonId: $seasonId,
                );
            }
        }
    }

    public function restore(Ticket $ticket): void
    {
        $this->stockLedger->reverseAllOf($ticket);
    }
}
