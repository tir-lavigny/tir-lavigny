<?php

namespace App\Http\Controllers\BackOffice\Register;

use App\Domains\Catalog\Actions\PriceLists\ApplyPriceList;
use App\Domains\Catalog\Actions\PriceLists\CreatePriceList;
use App\Domains\Catalog\Actions\PriceLists\DeletePriceList;
use App\Domains\Catalog\Actions\PriceLists\DuplicatePriceList;
use App\Domains\Catalog\Actions\PriceLists\SyncPriceListPrices;
use App\Domains\Catalog\Actions\PriceLists\SyncPriceListProducts;
use App\Domains\Catalog\Actions\PriceLists\UpdatePriceList;
use App\Domains\Catalog\Models\PriceList;
use App\Domains\Catalog\Models\Product;
use App\Domains\Catalog\Services\PriceListComparison;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\Register\StorePriceListRequest;
use App\Http\Requests\BackOffice\Register\UpdatePriceListRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class PriceListController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage products', only: ['create', 'store', 'edit', 'update', 'destroy', 'preview', 'applyPreview', 'apply', 'syncFromCatalog', 'syncPrices', 'duplicate']),
        ];
    }

    public function index(PriceListComparison $comparison): Response
    {
        $allProductIds = Product::query()->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $priceLists = PriceList::query()
            ->with(['items.product' => fn ($query) => $query->withTrashed()])
            ->withCount('items')
            ->orderBy('name')
            ->get()
            ->map(fn (PriceList $priceList): array => [
                'id' => $priceList->id,
                'name' => $priceList->name,
                'notes' => $priceList->notes,
                'is_active' => $priceList->is_active,
                'last_applied_at' => $priceList->last_applied_at,
                'items_count' => $priceList->getAttribute('items_count'),
                'drift' => $comparison->drift($priceList, $allProductIds),
            ]);

        return Inertia::render('backOffice/Register/PriceLists/Index', [
            'priceLists' => $priceLists,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/Register/PriceLists/Create', [
            'products' => Product::query()->with('category')->orderBy('name')->get(),
        ]);
    }

    public function store(StorePriceListRequest $request, CreatePriceList $create): RedirectResponse
    {
        $create->execute($request->validated());

        return redirect()->route('bo.register.price-lists.index')->with('success', 'Liste de prix créée.');
    }

    public function edit(PriceList $priceList): Response
    {
        $priceList->load('items');

        return Inertia::render('backOffice/Register/PriceLists/Edit', [
            'priceList' => $priceList,
            'products' => Product::query()->with('category')->orderBy('name')->get(),
        ]);
    }

    public function update(UpdatePriceListRequest $request, PriceList $priceList, UpdatePriceList $update): RedirectResponse
    {
        $update->execute($priceList, $request->validated());

        return redirect()->route('bo.register.price-lists.index')->with('success', 'Liste de prix mise à jour.');
    }

    public function destroy(PriceList $priceList, DeletePriceList $delete): RedirectResponse
    {
        $delete->execute($priceList);

        return redirect()->route('bo.register.price-lists.index')->with('success', 'Liste de prix supprimée.');
    }

    public function preview(PriceList $priceList, PriceListComparison $comparison): JsonResponse
    {
        return response()->json($comparison->preview($priceList));
    }

    public function applyPreview(PriceList $priceList, PriceListComparison $comparison): Response
    {
        return Inertia::render('backOffice/Register/PriceLists/Apply', [
            'priceList' => $priceList,
            'preview' => $comparison->preview($priceList),
        ]);
    }

    public function apply(PriceList $priceList, ApplyPriceList $apply): RedirectResponse
    {
        $result = $apply->execute($priceList);

        return back()->with('success', "Prix appliqués : {$result['updated']} produit(s) mis à jour, {$result['skipped']} ignoré(s).");
    }

    public function syncFromCatalog(PriceList $priceList, SyncPriceListProducts $sync): RedirectResponse
    {
        $result = $sync->execute($priceList);

        return back()->with('success', "Liste synchronisée : {$result['added']} produit(s) ajouté(s), {$result['removed']} retiré(s).");
    }

    public function syncPrices(PriceList $priceList, SyncPriceListPrices $sync): RedirectResponse
    {
        $result = $sync->execute($priceList);

        return back()->with('success', "Prix de la liste synchronisés : {$result['updated']} prix mis à jour, {$result['skipped']} ignoré(s).");
    }

    public function duplicate(PriceList $priceList, DuplicatePriceList $duplicate): RedirectResponse
    {
        $copy = $duplicate->execute($priceList);

        return redirect()->route('bo.register.price-lists.edit', $copy)->with('success', 'Liste de prix dupliquée.');
    }
}
