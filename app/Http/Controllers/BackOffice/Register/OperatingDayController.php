<?php

namespace App\Http\Controllers\BackOffice\Register;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Actions\Days\CloseDay;
use App\Domains\Register\Actions\Days\OpenDay;
use App\Domains\Register\Actions\Days\ReopenDay;
use App\Domains\Register\Actions\Days\UpdateCashRemark;
use App\Domains\Register\Actions\Tickets\RecordCorrection;
use App\Domains\Register\Exceptions\CorrectionNotPossible;
use App\Domains\Register\Exceptions\OperatingDayNotOpen;
use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Services\SeasonCashLedger;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\Register\StoreOperatingDayRequest;
use App\Http\Requests\BackOffice\Register\UpdateOperatingDayRequest;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

class OperatingDayController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:manage operating days', only: ['update']),
        ];
    }

    public function index(Request $request): Response
    {
        $query = OperatingDay::with('season')->orderBy('date', 'desc');

        if ($seasonId = $request->input('season_id')) {
            $query->where('season_id', $seasonId);
        }

        $days = $query->paginate(15)->withQueryString();

        return Inertia::render('backOffice/Register/OperatingDays/Index', [
            'operatingDays' => $days,
            'filters' => ['season_id' => $seasonId ?? null],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/Register/OperatingDays/Create', [
            'seasons' => Season::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreOperatingDayRequest $request, OpenDay $openDay): RedirectResponse
    {
        $day = $openDay->execute($request->integer('season_id'), $request->input('date'));

        return redirect()->route('bo.register.operating-days.show', $day)
            ->with('success', 'Journée ouverte avec succès.');
    }

    public function show(OperatingDay $operatingDay, SeasonCashLedger $cashLedger): Response
    {
        $operatingDay->load([
            'tickets' => fn ($q) => $q->withTrashed(),
            'tickets.member',
            'tickets.ticketItems' => fn ($q) => $q->withTrashed(),
            'tickets.ticketItems.product',
            'tickets.ticketItems.voucher',
            'tickets.stockLocation',
            'season',
        ]);

        $statement = $cashLedger->dayStatement($operatingDay);

        return Inertia::render('backOffice/Register/OperatingDays/Show', [
            'operatingDay' => $operatingDay,
            'correctionProduct' => Product::where('name', 'Correction')->first(),
            'openingBalance' => $statement['opening_balance'],
            'cashMovements' => $statement['cash_movements'],
            'laterClosedDaysCount' => $operatingDay->season->operatingDays()
                ->whereDate('date', '>', $operatingDay->date->toDateString())
                ->whereNotNull('closed_at')
                ->count(),
        ]);
    }

    public function storeCorrection(Request $request, OperatingDay $operatingDay, RecordCorrection $recordCorrection): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => [
                'required',
                'numeric',
                'decimal:0,2',
                'between:-99999999.99,99999999.99',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ((float) $value === 0.0) {
                        $fail('Le montant ne peut pas être zéro.');
                    }
                },
            ],
        ]);

        try {
            $recordCorrection->execute($operatingDay, (float) $validated['amount']);
        } catch (CorrectionNotPossible $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('bo.register.operating-days.show', $operatingDay)
            ->with('success', 'Ticket correctif enregistré.');
    }

    public function update(
        UpdateOperatingDayRequest $request,
        OperatingDay $operatingDay,
        CloseDay $closeDay,
        ReopenDay $reopenDay,
        UpdateCashRemark $updateCashRemark,
    ): RedirectResponse {
        $status = $request->input('status');

        if ($status === 'closed') {
            try {
                $closeDay->execute($operatingDay, $operatingDay->cash_remark);
            } catch (OperatingDayNotOpen) {
                return back()->with('error', 'Cette journée est déjà fermée.');
            }

            $message = 'Journée fermée.';
        } elseif ($status === 'open') {
            $reopenDay->execute($operatingDay);
            $message = 'Journée rouverte.';
        } else {
            $updateCashRemark->execute($operatingDay, $request->input('cash_remark', $operatingDay->cash_remark));
            $message = 'Journée mise à jour.';
        }

        return redirect()->route('bo.register.operating-days.show', $operatingDay)
            ->with('success', $message);
    }
}
