<?php

namespace App\Http\Controllers\BackOffice\Register;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Voucher;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\Register\StoreVoucherRequest;
use App\Http\Requests\BackOffice\Register\UpdateVoucherRequest;
use App\Models\Member;
use App\Traits\PaginatesWithinRange;
use App\Traits\RedirectsToPreviousList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class VoucherController extends Controller implements HasMiddleware
{
    use PaginatesWithinRange;
    use RedirectsToPreviousList;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage vouchers', only: ['create', 'store', 'edit', 'update', 'destroy']),
        ];
    }

    public function index(): Response
    {
        $query = Voucher::with(['product', 'season', 'member', 'ticketItems'])->latest('id');
        $vouchers = $this->paginateWithinRange($query, 15);

        return Inertia::render('backOffice/Register/Vouchers/Index', [
            'vouchers' => $vouchers,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/Register/Vouchers/Create', [
            'products' => Product::orderBy('name')->get(),
            'seasons' => Season::orderBy('name')->get(),
            'members' => Member::query()->active()->orderByName()->get(),
        ]);
    }

    public function store(StoreVoucherRequest $request): RedirectResponse
    {
        Voucher::create($request->validated());

        return redirect()->route('bo.register.vouchers.index')->with('success', 'Bon créé.');
    }

    public function edit(Voucher $voucher): Response
    {
        $voucher->load([
            'product',
            'season',
            'member' => fn ($query) => $query->withTrashed(),
        ]);

        $members = Member::query()->active()->orderByName()->get();

        if ($voucher->member && ! $members->contains('id', $voucher->member_id)) {
            $members->push($voucher->member);
        }

        return Inertia::render('backOffice/Register/Vouchers/Edit', [
            'voucher' => $voucher,
            'products' => Product::orderBy('name')->get(),
            'seasons' => Season::orderBy('name')->get(),
            'members' => $members,
        ]);
    }

    public function update(UpdateVoucherRequest $request, Voucher $voucher): RedirectResponse
    {
        try {
            $voucher->update($request->validated());
        } catch (HttpExceptionInterface $e) {
            Log::warning('Voucher update blocked', [
                'voucher_id' => $voucher->id,
                'reason' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('bo.register.vouchers.index')->with('success', 'Bon mis à jour.');
    }

    public function destroy(Voucher $voucher): RedirectResponse
    {
        try {
            $voucher->delete();
        } catch (HttpExceptionInterface $e) {
            Log::warning('Voucher deletion blocked', [
                'voucher_id' => $voucher->id,
                'reason' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        }

        return $this->redirectToPreviousList('bo.register.vouchers.index')->with('success', 'Bon supprimé.');
    }
}
