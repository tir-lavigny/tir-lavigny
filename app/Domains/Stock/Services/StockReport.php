<?php

namespace App\Domains\Stock\Services;

use App\Domains\Catalog\Models\Product;
use App\Domains\Stock\Contracts\StockMovementSource;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockArchivedMovement;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

class StockReport
{
    public function __construct(
        private readonly StockLevels $stockLevels,
    ) {}

    /**
     * @return iterable<array<string, int|string>>
     */
    public function levelRows(CarbonInterface $firstDay, CarbonInterface $lastDay): iterable
    {
        $locations = StockLocation::where('active', true)->orderBy('name')->get();
        $stockableProducts = Product::where('is_stockable', true)->orderBy('name')->get();

        $currentStock = $this->getCurrentStock($locations);
        $activities = $this->getActivities($firstDay, $lastDay);

        foreach ($locations as $location) {
            foreach ($stockableProducts as $product) {
                $activity = $activities[$location->id][$product->id] ?? [];

                yield [
                    'Lieu' => $location->name,
                    'Produit' => $product->name,
                    'Stock actuel' => $currentStock[$location->id][$product->id] ?? 0,
                    'Ventes' => abs($activity['sale_qty'] ?? 0),
                    'Pertes' => abs($activity['loss_qty'] ?? 0),
                    'Entrées transferts' => $activity['transfer_in_qty'] ?? 0,
                    'Sorties transferts' => abs($activity['transfer_out_qty'] ?? 0),
                    'Ajustements' => $activity['adjustment_qty'] ?? 0,
                    'Retours' => $activity['return_qty'] ?? 0,
                    'Réversions' => $activity['reversal_qty'] ?? 0,
                    'Variation saison' => $activity['variation_qty'] ?? 0,
                ];
            }
        }
    }

    /**
     * @return iterable<array<string, int|string>>
     */
    public function movementRows(CarbonInterface $firstDay, CarbonInterface $lastDay): iterable
    {
        $movements = $this->movementsBetween($firstDay, $lastDay)
            ->with(['stockLocation', 'product'])
            ->orderBy('created_at')
            ->get();

        foreach ($movements as $movement) {
            $createdAt = $movement->created_at->setTimezone('Europe/Zurich');

            yield [
                'Date' => $createdAt->format('d.m.Y'),
                'Heure' => $createdAt->format('H:i'),
                'Lieu' => $movement->stockLocation->name,
                'Produit' => $movement->product->name,
                'Type' => $this->getTypeLabel($movement->type),
                'Quantité' => $movement->quantity,
                'Motif' => $movement->reason ?? '',
                'Référence' => $this->getReferenceLabel($movement),
            ];
        }
    }

    /**
     * @param  Collection<int, StockLocation>  $locations
     * @return array<int, array<int, int>>
     */
    private function getCurrentStock(Collection $locations): array
    {
        $result = [];

        foreach ($locations as $location) {
            $stocks = $this->stockLevels->forLocation($location);
            foreach ($stocks as $stock) {
                $result[$location->id][$stock['product_id']] = $stock['quantity'];
            }
        }

        return $result;
    }

    /**
     * @return array<int, array<int, array<string, int>>>
     */
    private function getActivities(CarbonInterface $firstDay, CarbonInterface $lastDay): array
    {
        $rows = $this->movementsBetween($firstDay, $lastDay)
            ->toBase()
            ->select(
                'stock_location_id',
                'product_id',
                DB::raw("SUM(CASE WHEN type = 'sale' THEN quantity ELSE 0 END) as sale_qty"),
                DB::raw("SUM(CASE WHEN type = 'loss' THEN quantity ELSE 0 END) as loss_qty"),
                DB::raw("SUM(CASE WHEN type = 'transfer' AND quantity > 0 THEN quantity ELSE 0 END) as transfer_in_qty"),
                DB::raw("SUM(CASE WHEN type = 'transfer' AND quantity < 0 THEN quantity ELSE 0 END) as transfer_out_qty"),
                DB::raw("SUM(CASE WHEN type = 'adjustment' THEN quantity ELSE 0 END) as adjustment_qty"),
                DB::raw("SUM(CASE WHEN type = 'return' THEN quantity ELSE 0 END) as return_qty"),
                DB::raw("SUM(CASE WHEN type = 'reversal' THEN quantity ELSE 0 END) as reversal_qty"),
                DB::raw('SUM(quantity) as variation_qty'),
            )
            ->groupBy('stock_location_id', 'product_id')
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[$row->stock_location_id][$row->product_id] = [
                'sale_qty' => (int) $row->sale_qty,
                'loss_qty' => (int) $row->loss_qty,
                'transfer_in_qty' => (int) $row->transfer_in_qty,
                'transfer_out_qty' => (int) $row->transfer_out_qty,
                'adjustment_qty' => (int) $row->adjustment_qty,
                'return_qty' => (int) $row->return_qty,
                'reversal_qty' => (int) $row->reversal_qty,
                'variation_qty' => (int) $row->variation_qty,
            ];
        }

        return $result;
    }

    /**
     * Includes the movements archived by a compaction.
     *
     * @return Builder<StockMovement>
     */
    private function movementsBetween(CarbonInterface $firstDay, CarbonInterface $lastDay): Builder
    {
        $columns = ['stock_location_id', 'product_id', 'quantity', 'type', 'reference_type', 'reference_id', 'reason'];

        $movements = StockMovement::select([...$columns, 'created_at'])
            ->toBase()
            ->unionAll(StockArchivedMovement::select([...$columns, 'original_created_at'])->toBase());

        return StockMovement::query()
            ->fromSub($movements, 'stock_movements')
            ->where('created_at', '>=', $firstDay->copy()->startOfDay())
            ->where('created_at', '<=', $lastDay->copy()->endOfDay());
    }

    private function getTypeLabel(StockMovementType $type): string
    {
        return match ($type) {
            StockMovementType::Initial => 'Initial',
            StockMovementType::Purchase => 'Achat',
            StockMovementType::Sale => 'Vente',
            StockMovementType::Return => 'Retour',
            StockMovementType::Transfer => 'Transfert',
            StockMovementType::Loss => 'Perte',
            StockMovementType::Adjustment => 'Ajustement',
            StockMovementType::Reversal => 'Annulation',
        };
    }

    private function getReferenceLabel(StockMovement $movement): string
    {
        if ($movement->reference_type === null || $movement->reference_id === null) {
            return '';
        }

        $source = Relation::getMorphedModel($movement->reference_type);

        return $source !== null && is_subclass_of($source, StockMovementSource::class)
            ? $source::stockMovementLabel($movement->reference_id)
            : '';
    }
}
