<?php

namespace App\Http\Controllers\BackOffice\Invoicing;

use App\Domains\Invoicing\Actions\Customers\CreateBillingCustomer;
use App\Domains\Invoicing\Actions\Customers\DeleteBillingCustomer;
use App\Domains\Invoicing\Actions\Customers\SyncMemberBillingCustomer;
use App\Domains\Invoicing\Actions\Customers\UpdateBillingCustomer;
use App\Domains\Invoicing\Enums\BillingCustomerType;
use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Exceptions\BillingCustomerInUse;
use App\Domains\Invoicing\Exceptions\CannotInvoiceAnonymizedMember;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Services\AuditTrailPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\BackOffice\Invoicing\StoreBillingCustomerRequest;
use App\Http\Requests\BackOffice\Invoicing\SyncMemberBillingCustomerRequest;
use App\Http\Requests\BackOffice\Invoicing\UpdateBillingCustomerRequest;
use App\Http\Resources\BackOffice\Invoicing\BillingCustomerResource;
use App\Http\Resources\BackOffice\MemberReferenceResource;
use App\Models\Member;
use App\Traits\PaginatesWithinRange;
use App\Traits\RedirectsToPreviousList;
use App\Traits\SearchesAccentInsensitively;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BillingCustomerController extends Controller
{
    use PaginatesWithinRange;
    use RedirectsToPreviousList;
    use SearchesAccentInsensitively;

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', BillingCustomer::class);

        $search = $request->input('search');
        $type = $request->input('type');
        $delivery = $request->input('delivery');

        $query = BillingCustomer::query()->with('member');

        if (in_array($type, array_column(BillingCustomerType::cases(), 'value'), true)) {
            $query->where('type', $type);
        }

        if (in_array($delivery, array_column(InvoiceDeliveryMethod::cases(), 'value'), true)) {
            $query->where('preferred_invoice_delivery', $delivery);
        }

        $this->whereEveryWordAccentInsensitiveLike($query, ['first_name', 'last_name', 'organization_name', 'email'], $search);

        return Inertia::render('backOffice/Invoicing/BillingCustomers/Index', [
            'billingCustomers' => $this->paginateWithinRange(
                $query->orderByDisplayName(),
                20,
            )->withQueryString()->through(fn (BillingCustomer $customer): BillingCustomerResource => new BillingCustomerResource($customer)),
            'filters' => [
                'search' => $search,
                'type' => $type,
                'delivery' => $delivery,
            ],
            'types' => $this->typeOptions(),
            'deliveryMethods' => $this->deliveryOptions(),
            'members' => $request->user()->can('create', BillingCustomer::class)
                ? Member::query()
                    ->whereNull('anonymized_at')
                    ->whereNotIn('id', BillingCustomer::query()->whereNotNull('member_id')->select('member_id'))
                    ->orderByName()
                    ->get(['id', 'first_name', 'last_name', 'email'])
                    ->mapInto(MemberReferenceResource::class)
                : [],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('backOffice/Invoicing/BillingCustomers/Create', [
            'types' => $this->typeOptions(),
            'deliveryMethods' => $this->deliveryOptions(),
        ]);
    }

    public function store(StoreBillingCustomerRequest $request, CreateBillingCustomer $create): RedirectResponse
    {
        $billingCustomer = $create->execute($request->validated());

        return redirect()
            ->route('bo.invoicing.billing-customers.edit', $billingCustomer)
            ->with('success', 'Client de facturation créé.');
    }

    public function edit(BillingCustomer $billingCustomer, AuditTrailPresenter $auditTrail): Response
    {
        Gate::authorize('view', $billingCustomer);

        $billingCustomer->load('member');

        return Inertia::render('backOffice/Invoicing/BillingCustomers/Edit', [
            'billingCustomer' => new BillingCustomerResource($billingCustomer),
            'auditLogs' => $auditTrail->present($billingCustomer),
            'types' => $this->typeOptions(),
            'deliveryMethods' => $this->deliveryOptions(),
        ]);
    }

    public function update(
        UpdateBillingCustomerRequest $request,
        BillingCustomer $billingCustomer,
        UpdateBillingCustomer $update,
    ): RedirectResponse {
        $update->execute($billingCustomer, $request->validated());

        return redirect()
            ->route('bo.invoicing.billing-customers.edit', $billingCustomer)
            ->with('success', 'Client de facturation mis à jour.');
    }

    public function destroy(BillingCustomer $billingCustomer, DeleteBillingCustomer $delete): RedirectResponse
    {
        Gate::authorize('delete', $billingCustomer);

        try {
            $delete->execute($billingCustomer);
        } catch (BillingCustomerInUse $exception) {
            return back()->withErrors(['action' => $exception->getMessage()]);
        }

        return $this->redirectToPreviousList('bo.invoicing.billing-customers.index')
            ->with('success', 'Client de facturation supprimé.');
    }

    public function syncMember(
        SyncMemberBillingCustomerRequest $request,
        SyncMemberBillingCustomer $sync,
    ): RedirectResponse {
        $member = Member::findOrFail($request->integer('member_id'));

        try {
            $billingCustomer = $sync->execute($member);
        } catch (CannotInvoiceAnonymizedMember) {
            return back()->withErrors(['action' => 'Ce membre est anonymisé et ne peut pas être facturé.']);
        }

        return redirect()
            ->route('bo.invoicing.billing-customers.edit', $billingCustomer)
            ->with('success', 'Client de facturation créé depuis le membre.');
    }

    public function syncExisting(
        BillingCustomer $billingCustomer,
        SyncMemberBillingCustomer $sync,
    ): RedirectResponse {
        Gate::authorize('update', $billingCustomer);

        if ($billingCustomer->member === null) {
            return back()->withErrors(['action' => 'Ce client de facturation n\'est pas lié à un membre.']);
        }

        try {
            $sync->execute($billingCustomer->member);
        } catch (CannotInvoiceAnonymizedMember) {
            return back()->withErrors(['action' => 'Ce membre est anonymisé et ne peut pas être facturé.']);
        }

        return redirect()
            ->route('bo.invoicing.billing-customers.edit', $billingCustomer)
            ->with('success', 'Client de facturation synchronisé avec le membre.');
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function typeOptions(): array
    {
        return array_map(
            fn (BillingCustomerType $type): array => ['value' => $type->value, 'label' => $type->label()],
            BillingCustomerType::cases(),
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
}
