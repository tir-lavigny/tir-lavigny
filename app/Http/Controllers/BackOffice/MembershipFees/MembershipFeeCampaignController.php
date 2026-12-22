<?php

namespace App\Http\Controllers\BackOffice\MembershipFees;

use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Exceptions\InvoicingSettingsMissing;
use App\Domains\Invoicing\Services\InvoicingSettingsService;
use App\Domains\MembershipFees\Actions\CreateFeeCampaign;
use App\Domains\MembershipFees\Actions\DeleteFeeCampaign;
use App\Domains\MembershipFees\Actions\ExcludeCampaignMember;
use App\Domains\MembershipFees\Actions\GenerateFeeInvoices;
use App\Domains\MembershipFees\Actions\IncludeCampaignMember;
use App\Domains\MembershipFees\Actions\PreviewFeeCampaign;
use App\Domains\MembershipFees\Actions\RefreshFeeCampaignBaseAmounts;
use App\Domains\MembershipFees\Actions\ReinvoiceCampaignMember;
use App\Domains\MembershipFees\Actions\ReopenFeeCampaign;
use App\Domains\MembershipFees\Actions\StartCampaignInvoiceIssuance;
use App\Domains\MembershipFees\Actions\UpdateCampaignMemberDelivery;
use App\Domains\MembershipFees\Actions\UpdateCampaignMemberDiscount;
use App\Domains\MembershipFees\Actions\UpdateFeeCampaign;
use App\Domains\MembershipFees\Actions\ValidateCampaign;
use App\Domains\MembershipFees\Actions\ValidateCampaignMember;
use App\Domains\MembershipFees\Enums\CampaignMemberStatus;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Exceptions\MembershipFeeException;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeCampaignMember;
use App\Domains\MembershipFees\Services\MembershipFeeCampaignExportService;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\MembershipFees\ExportCampaignMembersRequest;
use App\Http\Requests\BackOffice\MembershipFees\StoreMembershipFeeCampaignRequest;
use App\Http\Requests\BackOffice\MembershipFees\UpdateCampaignMemberDeliveryRequest;
use App\Http\Requests\BackOffice\MembershipFees\UpdateCampaignMemberDiscountRequest;
use App\Http\Requests\BackOffice\MembershipFees\UpdateMembershipFeeCampaignRequest;
use App\Http\Resources\BackOffice\MembershipFees\MembershipFeeCampaignActivityLogResource;
use App\Http\Resources\BackOffice\MembershipFees\MembershipFeeCampaignMemberResource;
use App\Http\Resources\BackOffice\MembershipFees\MembershipFeeCampaignResource;
use App\Models\Member;
use App\Support\Money;
use App\Support\SpreadsheetExporter;
use App\Traits\PaginatesWithinRange;
use App\Traits\RedirectsToPreviousList;
use App\Traits\SearchesAccentInsensitively;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MembershipFeeCampaignController extends Controller
{
    use PaginatesWithinRange;
    use RedirectsToPreviousList;
    use SearchesAccentInsensitively;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', MembershipFeeCampaign::class);

        $search = $request->input('search');
        $status = $request->input('status');
        $year = $request->integer('year') ?: null;

        $query = MembershipFeeCampaign::query()
            ->withCount('members')
            ->withCount([
                'invoices as draft_invoices_count' => fn (Builder $query) => $query->where('status', InvoiceStatus::Draft->value),
                'invoices as non_draft_invoices_count' => fn (Builder $query) => $query->where('status', '!=', InvoiceStatus::Draft->value),
            ]);

        if (in_array($status, array_column(MembershipFeeCampaignStatus::cases(), 'value'), true)) {
            $query->where('status', $status);
        }

        if ($year !== null) {
            $query->where('year', $year);
        }

        $this->whereAccentInsensitiveLike($query, ['name'], $search);

        return Inertia::render('backOffice/Invoicing/MembershipFeeCampaigns/Index', [
            'campaigns' => $this->paginateWithinRange($query->orderByDesc('year'), 20)
                ->withQueryString()
                ->through(fn (MembershipFeeCampaign $campaign): MembershipFeeCampaignResource => new MembershipFeeCampaignResource($campaign)),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'year' => $year,
            ],
            'statuses' => $this->campaignStatusOptions(),
            'years' => $this->yearOptions(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', MembershipFeeCampaign::class);

        return Inertia::render('backOffice/Invoicing/MembershipFeeCampaigns/Create');
    }

    public function store(StoreMembershipFeeCampaignRequest $request, CreateFeeCampaign $create): RedirectResponse
    {
        $campaign = $create->execute($request->validated(), $request->user());

        return redirect()
            ->route('bo.invoicing.membership-fee-campaigns.show', $campaign)
            ->with('success', 'Campagne créée. Générez l’aperçu pour calculer les cotisations.');
    }

    public function show(
        MembershipFeeCampaign $membershipFeeCampaign,
        Request $request,
        InvoicingSettingsService $settings,
    ): Response {
        Gate::authorize('view', $membershipFeeCampaign);

        $search = $request->input('search');
        $memberStatus = $request->input('member_status');

        $members = $membershipFeeCampaign->members()->getQuery()
            ->with(['member', 'feeType', 'invoice', 'validator'])
            ->when(in_array($memberStatus, array_column(CampaignMemberStatus::cases(), 'value'), true), fn (Builder $query) => $query->where('status', $memberStatus))
            ->when(filled($search), function (Builder $query) use ($search): void {
                $memberQuery = Member::query();
                $this->whereEveryWordAccentInsensitiveLike($memberQuery, ['first_name', 'last_name', 'email'], $search);
                $query->whereIn('member_id', $memberQuery->select('id'));
            })
            ->orderByMemberName();

        return Inertia::render('backOffice/Invoicing/MembershipFeeCampaigns/Show', [
            'campaign' => new MembershipFeeCampaignResource($membershipFeeCampaign),
            'members' => $this->paginateWithinRange($members, 50)
                ->withQueryString()
                ->through(fn (MembershipFeeCampaignMember $campaignMember): MembershipFeeCampaignMemberResource => new MembershipFeeCampaignMemberResource($campaignMember)),
            'filters' => [
                'search' => $search,
                'member_status' => $memberStatus,
            ],
            'summary' => $this->summary($membershipFeeCampaign),
            'activityLogs' => $membershipFeeCampaign->activityLogs()
                ->with(['user', 'campaignMember.member'])
                ->limit(50)
                ->get()
                ->mapInto(MembershipFeeCampaignActivityLogResource::class),
            'memberStatuses' => $this->memberStatusOptions(),
            'deliveryMethods' => $this->deliveryOptions(),
            'invoicingConfigured' => $settings->isConfigured(),
            'canIssueInvoices' => $request->user()?->can('issueInvoices', $membershipFeeCampaign) ?? false,
            'isIssuing' => $membershipFeeCampaign->isIssuing(),
            'canReopenCampaign' => $request->user()?->can('reopen', $membershipFeeCampaign) ?? false,
            'canRefreshBaseAmounts' => $request->user()?->can('refreshBaseAmounts', $membershipFeeCampaign) ?? false,
            'canDeleteCampaign' => $request->user()?->can('delete', $membershipFeeCampaign) ?? false,
        ]);
    }

    public function edit(MembershipFeeCampaign $membershipFeeCampaign): Response|RedirectResponse
    {
        Gate::authorize('update', $membershipFeeCampaign);

        return Inertia::render('backOffice/Invoicing/MembershipFeeCampaigns/Edit', [
            'campaign' => new MembershipFeeCampaignResource($membershipFeeCampaign),
        ]);
    }

    public function update(
        UpdateMembershipFeeCampaignRequest $request,
        MembershipFeeCampaign $membershipFeeCampaign,
        UpdateFeeCampaign $update,
    ): RedirectResponse {
        try {
            $update->execute($membershipFeeCampaign, $request->validated(), $request->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return redirect()
            ->route('bo.invoicing.membership-fee-campaigns.show', $membershipFeeCampaign)
            ->with('success', 'Campagne mise à jour.');
    }

    public function preview(
        MembershipFeeCampaign $membershipFeeCampaign,
        PreviewFeeCampaign $preview,
    ): RedirectResponse {
        Gate::authorize('preview', $membershipFeeCampaign);

        try {
            $preview->execute($membershipFeeCampaign, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Aperçu de la campagne généré.');
    }

    public function refreshBaseAmounts(
        MembershipFeeCampaign $membershipFeeCampaign,
        RefreshFeeCampaignBaseAmounts $refresh,
    ): RedirectResponse {
        Gate::authorize('refreshBaseAmounts', $membershipFeeCampaign);

        try {
            $result = $refresh->execute($membershipFeeCampaign, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        $message = "{$result['updated']} montant(s) de base recalculé(s).";

        if ($result['skipped'] > 0) {
            $message .= " {$result['skipped']} membre(s) supprimé(s) ignoré(s).";
        }

        return back()->with('success', $message);
    }

    public function destroy(
        MembershipFeeCampaign $membershipFeeCampaign,
        DeleteFeeCampaign $delete,
    ): RedirectResponse {
        Gate::authorize('delete', $membershipFeeCampaign);

        try {
            $delete->execute($membershipFeeCampaign, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return $this->redirectToPreviousList('bo.invoicing.membership-fee-campaigns.index')
            ->with('success', 'Campagne supprimée.');
    }

    public function validateCampaign(
        MembershipFeeCampaign $membershipFeeCampaign,
        ValidateCampaign $validate,
    ): RedirectResponse {
        Gate::authorize('validate', $membershipFeeCampaign);

        try {
            $result = $validate->execute($membershipFeeCampaign, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        if ($result['errors'] !== []) {
            return back()->with(
                'warning',
                "{$result['validated']} membre(s) validé(s). ".count($result['errors']).' membre(s) en erreur : '.$result['errors'][0],
            );
        }

        return back()->with('success', 'Campagne validée.');
    }

    public function generateInvoices(
        MembershipFeeCampaign $membershipFeeCampaign,
        GenerateFeeInvoices $generate,
    ): RedirectResponse {
        Gate::authorize('generateInvoices', $membershipFeeCampaign);

        try {
            $result = $generate->execute($membershipFeeCampaign, request()->user());
        } catch (MembershipFeeException|InvoicingSettingsMissing $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', "{$result['generated']} facture(s) brouillon générée(s).");
    }

    public function issueInvoices(
        MembershipFeeCampaign $membershipFeeCampaign,
        StartCampaignInvoiceIssuance $start,
    ): RedirectResponse {
        Gate::authorize('issueInvoices', $membershipFeeCampaign);

        try {
            $count = $start->execute($membershipFeeCampaign, request()->user());
        } catch (MembershipFeeException|InvoicingSettingsMissing $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', "Émission de {$count} facture(s) lancée. Elle démarre dans la minute.");
    }

    public function reopen(
        MembershipFeeCampaign $membershipFeeCampaign,
        ReopenFeeCampaign $reopen,
    ): RedirectResponse {
        Gate::authorize('reopen', $membershipFeeCampaign);

        try {
            $reopen->execute($membershipFeeCampaign, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Campagne rouverte. Les membres déjà facturés ne seront pas facturés à nouveau.');
    }

    public function updateDiscount(
        UpdateCampaignMemberDiscountRequest $request,
        MembershipFeeCampaign $membershipFeeCampaign,
        MembershipFeeCampaignMember $campaignMember,
        UpdateCampaignMemberDiscount $update,
    ): RedirectResponse {
        $this->assertCampaignMember($membershipFeeCampaign, $campaignMember);

        try {
            $update->execute(
                $campaignMember,
                Money::toCents((string) $request->validated('discount')) ?? 0,
                $request->validated('reason'),
                $request->user(),
            );
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Remise mise à jour.');
    }

    public function updateDelivery(
        UpdateCampaignMemberDeliveryRequest $request,
        MembershipFeeCampaign $membershipFeeCampaign,
        MembershipFeeCampaignMember $campaignMember,
        UpdateCampaignMemberDelivery $update,
    ): RedirectResponse {
        $this->assertCampaignMember($membershipFeeCampaign, $campaignMember);

        try {
            $update->execute(
                $campaignMember,
                InvoiceDeliveryMethod::from((string) $request->validated('delivery_method')),
                $request->user(),
            );
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Mode d’envoi mis à jour.');
    }

    public function validateMember(
        MembershipFeeCampaign $membershipFeeCampaign,
        MembershipFeeCampaignMember $campaignMember,
        ValidateCampaignMember $validate,
    ): RedirectResponse {
        Gate::authorize('manageMembers', $membershipFeeCampaign);
        $this->assertCampaignMember($membershipFeeCampaign, $campaignMember);

        try {
            $validate->execute($campaignMember, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Membre validé.');
    }

    public function excludeMember(
        MembershipFeeCampaign $membershipFeeCampaign,
        MembershipFeeCampaignMember $campaignMember,
        ExcludeCampaignMember $exclude,
    ): RedirectResponse {
        Gate::authorize('manageMembers', $membershipFeeCampaign);
        $this->assertCampaignMember($membershipFeeCampaign, $campaignMember);

        try {
            $exclude->execute($campaignMember, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Membre exclu de la campagne.');
    }

    public function includeMember(
        MembershipFeeCampaign $membershipFeeCampaign,
        MembershipFeeCampaignMember $campaignMember,
        IncludeCampaignMember $include,
    ): RedirectResponse {
        Gate::authorize('manageMembers', $membershipFeeCampaign);
        $this->assertCampaignMember($membershipFeeCampaign, $campaignMember);

        try {
            $include->execute($campaignMember, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Membre réintégré dans la campagne.');
    }

    public function reinvoiceMember(
        MembershipFeeCampaign $membershipFeeCampaign,
        MembershipFeeCampaignMember $campaignMember,
        ReinvoiceCampaignMember $reinvoice,
    ): RedirectResponse {
        Gate::authorize('reinvoiceMember', $membershipFeeCampaign);
        $this->assertCampaignMember($membershipFeeCampaign, $campaignMember);

        try {
            $reinvoice->execute($campaignMember, request()->user());
        } catch (MembershipFeeException $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return back()->with('success', 'Membre prêt à être refacturé. Validez-le, puis générez les factures brouillon.');
    }

    public function export(
        ExportCampaignMembersRequest $request,
        MembershipFeeCampaign $membershipFeeCampaign,
        MembershipFeeCampaignExportService $export,
        SpreadsheetExporter $spreadsheet,
    ): StreamedResponse {
        Gate::authorize('view', $membershipFeeCampaign);

        $validated = $request->validated();
        $format = ($validated['format'] ?? null) === 'csv' ? 'csv' : 'xlsx';

        return $spreadsheet->download(
            'campagne-cotisation-'.$membershipFeeCampaign->year.'-'.now()->format('Y-m-d').'.'.$format,
            $format,
            $export->headers(),
            $export->rows($export->query($membershipFeeCampaign, [
                'search' => $validated['search'] ?? null,
                'member_status' => $validated['member_status'] ?? null,
            ])),
            $export->widths(),
        );
    }

    private function assertCampaignMember(
        MembershipFeeCampaign $campaign,
        MembershipFeeCampaignMember $campaignMember,
    ): void {
        abort_unless($campaignMember->membership_fee_campaign_id === $campaign->id, 404);
    }

    /**
     * @return array<string, int>
     */
    private function summary(MembershipFeeCampaign $campaign): array
    {
        $included = $campaign->includedMembers();

        return [
            'total' => $campaign->members()->count(),
            'included' => (clone $included)->count(),
            'pending' => (clone $included)->where('status', CampaignMemberStatus::Pending->value)->count(),
            'validated' => (clone $included)->where('status', CampaignMemberStatus::Validated->value)->count(),
            'excluded' => $campaign->members()->where('status', CampaignMemberStatus::Excluded->value)->count(),
            'invoiced' => (clone $included)->whereNotNull('invoice_id')->count(),
            'draft_invoices' => $campaign->invoices()->where('status', InvoiceStatus::Draft)->count(),
            'issued_invoices' => $campaign->invoices()->whereIn('status', [
                InvoiceStatus::Issued,
                InvoiceStatus::PartiallyPaid,
                InvoiceStatus::Paid,
            ])->count(),
            'base_cents' => (int) (clone $included)->sum('base_amount_cents'),
            'discount_cents' => (int) (clone $included)->sum('discount_amount_cents'),
            'final_cents' => (int) (clone $included)->sum('final_amount_cents'),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function campaignStatusOptions(): array
    {
        return array_map(
            fn (MembershipFeeCampaignStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            MembershipFeeCampaignStatus::cases(),
        );
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function memberStatusOptions(): array
    {
        return array_map(
            fn (CampaignMemberStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
            CampaignMemberStatus::cases(),
        );
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function deliveryOptions(): array
    {
        return array_map(
            fn (InvoiceDeliveryMethod $method): array => ['value' => $method->value, 'label' => $method->label()],
            InvoiceDeliveryMethod::cases(),
        );
    }

    /**
     * @return array<int, int>
     */
    private function yearOptions(): array
    {
        $currentYear = (int) now()->format('Y');

        return range($currentYear + 1, $currentYear - 5);
    }
}
