<?php

namespace App\Domains\Stock\Services;

use App\Domains\Catalog\Models\Product;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockArchivedMovement;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Writes the stock movements. A movement is never modified nor deleted: a mistake is compensated by an opposite one.
 */
class StockLedger
{
    /**
     * @param  int  $quantity  Positive = stock enters, negative = stock leaves
     * @param  Model|null  $reference  What caused the movement (ticket, count, transfer)
     */
    public function record(
        Product $product,
        StockLocation $location,
        int $quantity,
        StockMovementType $type,
        ?Model $reference = null,
        ?int $seasonId = null,
        ?string $reason = null,
    ): StockMovement {
        return StockMovement::create([
            'product_id' => $product->id,
            'stock_location_id' => $location->id,
            'quantity' => $quantity,
            'type' => $type,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'season_id' => $seasonId,
            'reason' => $reason,
        ]);
    }

    /**
     * @throws LogicException if the movement has already been reversed
     */
    public function reverse(StockMovement|StockArchivedMovement $movement): StockMovement
    {
        $this->guardAgainstDoubleReversal($movement);

        return $this->record(
            product: $movement->product,
            location: $movement->stockLocation,
            quantity: -$movement->quantity,
            type: StockMovementType::Reversal,
            reference: $movement->reference,
            seasonId: $movement->season_id,
            reason: $this->reversalReason($movement),
        );
    }

    public function reverseAllOf(Model $reference): void
    {
        foreach ([StockMovement::class, StockArchivedMovement::class] as $model) {
            $movements = $model::where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey())
                ->get();

            foreach ($movements as $movement) {
                $this->reverse($movement);
            }
        }
    }

    private function guardAgainstDoubleReversal(StockMovement|StockArchivedMovement $movement): void
    {
        $alreadyReversed = StockMovement::where('reference_type', $movement->reference_type)
            ->where('reference_id', $movement->reference_id)
            ->where('product_id', $movement->product_id)
            ->where('stock_location_id', $movement->stock_location_id)
            ->where('type', StockMovementType::Reversal)
            ->where('reason', 'LIKE', $this->reversalReason($movement))
            ->exists();

        if ($alreadyReversed) {
            throw new LogicException("Stock movement #{$movement->id} has already been reversed.");
        }
    }

    private function reversalReason(StockMovement|StockArchivedMovement $movement): string
    {
        $kind = $movement instanceof StockArchivedMovement ? 'archived stock movement' : 'stock movement';

        return "Reversal of {$kind} #{$movement->id}";
    }
}
