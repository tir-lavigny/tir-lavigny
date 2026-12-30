<?php

namespace App\Http\Controllers\BackOffice\Stock;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Stock\Actions\CompleteStockCount;
use App\Domains\Stock\Actions\CreateStockCount;
use App\Domains\Stock\Enums\StockCountType;
use App\Domains\Stock\Exceptions\StockCountAlreadyCompleted;
use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockLocation;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\Stock\CompleteStockCountRequest;
use App\Http\Requests\BackOffice\Stock\StoreStockCountRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class StockCountController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage stock', only: ['create', 'store', 'complete']),
        ];
    }

    public function index(): Response
    {
        $counts = StockCount::with('stockLocation')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return Inertia::render('backOffice/Stock/StockCounts/Index', [
            'counts' => $counts,
        ]);
    }

    public function create(): Response
    {
        $locations = StockLocation::where('active', true)->orderBy('name')->get();

        return Inertia::render('backOffice/Stock/StockCounts/Create', [
            'locations' => $locations,
        ]);
    }

    public function store(StoreStockCountRequest $request, CreateStockCount $action): RedirectResponse
    {
        $season = Season::current()->first();

        $location = StockLocation::findOrFail((int) $request->validated('stock_location_id'));
        $products = Product::where('is_stockable', true)->get();

        $action->execute(
            seasonId: $season?->id,
            location: $location,
            type: $request->enum('type', StockCountType::class),
            products: $products,
        );

        return redirect()->route('bo.stock.counts.index')->with('success', 'Inventaire créé.');
    }

    public function show(StockCount $stockCount): Response
    {
        $stockCount->load(['stockLocation', 'stockCountLines.product']);

        return Inertia::render('backOffice/Stock/StockCounts/Show', [
            'count' => $stockCount,
        ]);
    }

    public function complete(StockCount $stockCount, CompleteStockCountRequest $request, CompleteStockCount $action): RedirectResponse
    {
        /** @var array<int, array{product_id: int, counted_quantity: int}> $lines */
        $lines = $request->validated('lines');

        try {
            $action->execute($stockCount, array_map(intval(...), array_column($lines, 'counted_quantity', 'product_id')));
        } catch (StockCountAlreadyCompleted) {
            return redirect()->route('bo.stock.counts.show', $stockCount)->with('error', 'Cet inventaire est déjà terminé.');
        }

        return redirect()->route('bo.stock.counts.show', $stockCount)->with('success', 'Inventaire terminé.');
    }
}
