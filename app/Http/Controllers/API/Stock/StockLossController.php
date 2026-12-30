<?php

namespace App\Http\Controllers\API\Stock;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Stock\Actions\RecordStockLoss;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\Stock\StoreStockLossRequest;
use App\Http\Resources\StockMovementResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class StockLossController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:record stock loss', only: ['store']),
        ];
    }

    public function index(StockLocation $stockLocation, OperatingDay $operatingDay): JsonResponse
    {
        if (! $operatingDay->isOpen()) {
            return response()->json(['data' => []]);
        }

        if (! $stockLocation->exists) {
            return response()->json(['data' => []]);
        }

        $dayStart = $operatingDay->date->shiftTimezone('Europe/Zurich');

        $losses = StockMovement::withArchived()
            ->where('type', 'loss')
            ->where('created_at', '>=', $dayStart->copy()->utc())
            ->where('created_at', '<', $dayStart->copy()->addDay()->utc())
            ->where('stock_location_id', $stockLocation->id)
            ->with(['stockLocation', 'product'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => StockMovementResource::collection($losses)]);
    }

    public function store(StoreStockLossRequest $request, RecordStockLoss $action): JsonResponse
    {
        $operatingDay = OperatingDay::findOrFail((int) $request->validated('operating_day_id'));
        $stockLocation = StockLocation::findOrFail((int) $request->validated('stock_location_id'));

        if (! $operatingDay->isOpen()) {
            return response()->json(['data' => []], 400);
        }

        $product = Product::findOrFail((int) $request->validated('product_id'));

        $stockLoss = $action->execute(
            seasonId: $operatingDay->season_id,
            location: $stockLocation,
            product: $product,
            quantity: $request->validated('quantity'),
            reason: $request->validated('reason'),
        );

        return response()->json(['data' => new StockMovementResource($stockLoss)], 201);
    }
}
