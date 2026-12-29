<?php

namespace App\Http\Controllers\BackOffice\Register;

use App\Domains\Register\Models\Season;
use App\Domains\Register\Services\SeasonVoucherService;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\Register\StoreSeasonRequest;
use App\Http\Requests\BackOffice\Register\UpdateSeasonRequest;
use App\Models\Member;
use App\Support\Money;
use App\Traits\PaginatesWithinRange;
use App\Traits\RedirectsToPreviousList;
use App\Traits\SearchesAccentInsensitively;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class SeasonController extends Controller implements HasMiddleware
{
    use PaginatesWithinRange;
    use RedirectsToPreviousList;
    use SearchesAccentInsensitively;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage seasons', only: ['create', 'store', 'edit', 'update', 'destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = $request->input('search');

        $query = Season::query();
        $this->whereAccentInsensitiveLike($query, ['name'], $search);

        $seasons = $this->paginateWithinRange($query->orderBy('start_date', 'desc'), 15)->withQueryString();

        return Inertia::render('backOffice/Register/Seasons/Index', [
            'seasons' => $seasons,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/Register/Seasons/Create');
    }

    public function store(StoreSeasonRequest $request): RedirectResponse
    {
        Season::create($request->validated());

        return redirect()->route('bo.register.seasons.index')->with('success', 'Saison créée.');
    }

    public function show(Season $season): Response
    {
        $season->load([
            'operatingDays' => function ($query) {
                $query->orderBy('date');
            },
            'cashMovements' => function ($query) {
                $query->orderByDesc('occurred_at')->orderByDesc('id');
            },
        ]);

        return Inertia::render('backOffice/Register/Seasons/Show', [
            'season' => $season,
            'balanceSummary' => $season->balanceSummary(),
        ]);
    }

    public function edit(Season $season): Response
    {
        return Inertia::render('backOffice/Register/Seasons/Edit', [
            'season' => $season,
            'closedDaysCount' => $season->operatingDays()->whereNotNull('closed_at')->count(),
        ]);
    }

    public function update(UpdateSeasonRequest $request, Season $season): RedirectResponse
    {
        $data = $request->validated();
        $initialBalanceChanged = array_key_exists('initial_balance', $data)
            && Money::toCents($data['initial_balance']) !== $season->initial_balance_cents;

        DB::transaction(function () use ($season, $data, $initialBalanceChanged) {
            $season->update($data);

            if ($initialBalanceChanged) {
                $season->recalculateClosingBalances();
            }
        });

        return redirect()->route('bo.register.seasons.index')->with('success', 'Saison mise à jour.');
    }

    public function destroy(Season $season): RedirectResponse
    {
        try {
            $season->delete();

            return $this->redirectToPreviousList('bo.register.seasons.index')->with('success', 'Saison supprimée.');
        } catch (\Exception $e) {
            if ($e instanceof HttpExceptionInterface) {
                Log::warning('Season deletion blocked', [
                    'season_id' => $season->id,
                    'reason' => $e->getMessage(),
                ]);

                return back()->with('error', $e->getMessage());
            } else {
                report($e);

                Log::error('Season deletion failed', [
                    'season_id' => $season->id,
                    'exception' => $e,
                ]);
            }

            return back()->with('error', 'Impossible de supprimer la saison. Veuillez réessayer plus tard.');
        }
    }

    public function previewBaseVouchers(Season $season, SeasonVoucherService $service): JsonResponse
    {
        $basePackage = $service->getBasePackage();
        $products = $service->resolveProducts($basePackage);
        $plan = $service->computePlan($season, $basePackage, $products);
        $totalMembers = Member::active()->count();

        return response()->json([
            'plan' => $plan,
            'total_members' => $totalMembers,
        ]);
    }

    public function generateBaseVouchers(Season $season, SeasonVoucherService $service): RedirectResponse
    {
        $basePackage = $service->getBasePackage();

        try {
            $service->generateBaseVouchers($season, $basePackage);
        } catch (HttpExceptionInterface $e) {
            Log::warning('Base vouchers generation blocked', [
                'season_id' => $season->id,
                'reason' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Bons de base générés avec succès.');
    }
}
