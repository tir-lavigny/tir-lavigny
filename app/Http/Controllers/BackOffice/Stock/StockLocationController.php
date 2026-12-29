<?php

namespace App\Http\Controllers\BackOffice\Stock;

use App\Domains\Stock\Actions\CompactStockHistory;
use App\Domains\Stock\Actions\CreateStockLocation;
use App\Domains\Stock\Actions\UpdateStockLocation;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockSnapshot;
use App\Domains\Stock\Services\StockService;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\Stock\StoreStockLocationRequest;
use App\Http\Requests\BackOffice\Stock\UpdateStockLocationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class StockLocationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage stock', only: ['create', 'store', 'edit', 'update']),
            new Middleware('permission:compact stock', only: ['compact']),
        ];
    }

    public function index(): Response
    {
        $locations = StockLocation::orderBy('active', 'desc')
            ->orderBy('name')
            ->paginate(15);

        return Inertia::render('backOffice/Stock/StockLocations/Index', [
            'locations' => $locations,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/Stock/StockLocations/Create');
    }

    public function store(StoreStockLocationRequest $request, CreateStockLocation $action): RedirectResponse
    {
        $location = $action->execute($request->validated());

        return redirect()->route('bo.stock.locations.show', $location)->with('success', 'Emplacement créé.');
    }

    public function show(StockLocation $stockLocation, StockService $stockService): Response
    {
        $stock = $stockService->getStockForLocation($stockLocation);

        $movements = StockMovement::where('stock_location_id', $stockLocation->id)
            ->with('product')
            ->orderByDesc('created_at')
            ->paginate(15);

        $snapshots = StockSnapshot::where('stock_location_id', $stockLocation->id)
            ->with('stockSnapshotLines')
            ->orderByDesc('snapshot_at')
            ->get();

        return Inertia::render('backOffice/Stock/StockLocations/Show', [
            'location' => $stockLocation,
            'stock' => $stock,
            'movements' => $movements,
            'snapshots' => $snapshots,
        ]);
    }

    public function edit(StockLocation $stockLocation): Response
    {
        return Inertia::render('backOffice/Stock/StockLocations/Edit', [
            'location' => $stockLocation,
        ]);
    }

    public function update(StockLocation $stockLocation, UpdateStockLocationRequest $request, UpdateStockLocation $action): RedirectResponse
    {
        $action->execute($stockLocation, $request->validated());

        return redirect()->route('bo.stock.locations.show', $stockLocation)->with('success', 'Emplacement mis à jour.');
    }

    public function compact(StockLocation $stockLocation, CompactStockHistory $action): RedirectResponse
    {
        $action->execute($stockLocation);

        return redirect()->route('bo.stock.locations.show', $stockLocation)->with('success', 'Historique du stock compacté et anciens mouvements archivés.');
    }
}
