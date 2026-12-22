<?php

namespace App\Http\Controllers\BackOffice\MembershipFees;

use App\Domains\Invoicing\Services\AuditTrailPresenter;
use App\Domains\MembershipFees\Models\MembershipFeeType;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\MembershipFees\StoreMembershipFeeTypeRequest;
use App\Http\Requests\BackOffice\MembershipFees\UpdateMembershipFeeTypeRequest;
use App\Http\Resources\BackOffice\MembershipFees\MembershipFeeTypeResource;
use App\MemberStatus;
use App\Support\Money;
use App\Traits\PaginatesWithinRange;
use App\Traits\SearchesAccentInsensitively;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MembershipFeeTypeController extends Controller
{
    use PaginatesWithinRange;
    use SearchesAccentInsensitively;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', MembershipFeeType::class);

        $search = $request->input('search');
        $memberStatus = $request->input('member_status');

        $query = MembershipFeeType::query();

        if (in_array($memberStatus, MemberStatus::values(), true)) {
            $query->where('member_status', $memberStatus);
        }

        $this->whereAccentInsensitiveLike($query, ['name'], $search);

        return Inertia::render('backOffice/Invoicing/MembershipFeeTypes/Index', [
            'feeTypes' => $this->paginateWithinRange($query->orderByDesc('is_active')->orderBy('member_status')->orderBy('name'), 20)
                ->withQueryString()
                ->through(fn (MembershipFeeType $feeType): MembershipFeeTypeResource => new MembershipFeeTypeResource($feeType)),
            'filters' => [
                'search' => $search,
                'member_status' => $memberStatus,
            ],
            'memberStatuses' => $this->memberStatusOptions(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', MembershipFeeType::class);

        return Inertia::render('backOffice/Invoicing/MembershipFeeTypes/Create', [
            'memberStatuses' => $this->memberStatusOptions(),
        ]);
    }

    public function store(StoreMembershipFeeTypeRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        MembershipFeeType::create([
            'name' => (string) $validated['name'],
            'member_status' => (string) $validated['member_status'],
            'is_active' => (bool) $validated['is_active'],
            'description' => $validated['description'] ?? null,
            'amount_cents' => Money::toCents((string) $validated['amount']) ?? 0,
        ]);

        return to_route('bo.invoicing.membership-fee-types.index')
            ->with('success', 'Type de cotisation créé.');
    }

    public function edit(MembershipFeeType $membershipFeeType, AuditTrailPresenter $auditTrail): Response
    {
        Gate::authorize('update', $membershipFeeType);

        return Inertia::render('backOffice/Invoicing/MembershipFeeTypes/Edit', [
            'feeType' => new MembershipFeeTypeResource($membershipFeeType),
            'auditLogs' => $auditTrail->present($membershipFeeType),
            'memberStatuses' => $this->memberStatusOptions(),
        ]);
    }

    public function update(UpdateMembershipFeeTypeRequest $request, MembershipFeeType $membershipFeeType): RedirectResponse
    {
        $validated = $request->validated();

        $membershipFeeType->update([
            'name' => (string) $validated['name'],
            'member_status' => (string) $validated['member_status'],
            'is_active' => (bool) $validated['is_active'],
            'description' => $validated['description'] ?? null,
            'amount_cents' => Money::toCents((string) $validated['amount']) ?? 0,
        ]);

        return to_route('bo.invoicing.membership-fee-types.index')
            ->with('success', 'Type de cotisation mis à jour.');
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function memberStatusOptions(): array
    {
        return array_map(
            fn (MemberStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            MemberStatus::cases(),
        );
    }
}
