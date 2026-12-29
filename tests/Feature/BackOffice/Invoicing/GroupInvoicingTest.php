<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoicingSettings;
use App\Domains\Invoicing\Services\FinancialDocumentGenerator;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\IssuesInvoices;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class GroupInvoicingTest extends TestCase
{
    use IssuesInvoices;
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_creates_the_same_draft_for_each_customer_and_opens_the_list_on_them(): void
    {
        $this->invoicingAdmin();
        $zoe = $this->customer('Zoé', 'Abt', ['preferred_invoice_delivery' => InvoiceDeliveryMethod::Postal]);
        $alice = $this->customer('Alice', 'Martin', ['preferred_invoice_delivery' => InvoiceDeliveryMethod::Email]);
        $bob = $this->customer('Bob', 'Rochat', ['preferred_invoice_delivery' => InvoiceDeliveryMethod::Email, 'email' => null]);

        $response = $this->store(['billing_customer_ids' => [$zoe->id, $alice->id, $bob->id]]);

        $response->assertSessionHasNoErrors()
            ->assertRedirect(route('bo.invoicing.invoices.index', ['status' => 'draft', 'search' => 'Voyage 2027']));
        $invoices = Invoice::query()->with('items')->orderBy('id')->get();
        $this->assertSame(['Alice Martin', 'Bob Rochat', 'Zoé Abt'], $invoices->pluck('recipient_name')->all());
        $this->assertSame(['email', 'postal', 'postal'], $invoices->pluck('delivery_method.value')->all());
        $this->assertSame([12000, 12000, 12000], $invoices->pluck('total_cents')->all());
        $this->assertSame(['Voyage 2027'], $invoices->pluck('subject')->unique()->all());
        $this->assertSame([2, 2, 2], $invoices->map(fn (Invoice $invoice): int => $invoice->items->count())->all());
    }

    public function test_the_chosen_delivery_method_replaces_the_preferences(): void
    {
        $this->invoicingAdmin();
        $customers = [$this->customer('Alice', 'Martin'), $this->customer('Bob', 'Rochat')];

        $this->store([
            'billing_customer_ids' => array_column($customers, 'id'),
            'delivery_method' => 'postal',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, Invoice::query()->where('delivery_method', InvoiceDeliveryMethod::Postal)->count());
    }

    public function test_creates_the_billing_customer_of_a_member_who_has_none(): void
    {
        $this->invoicingAdmin();
        $member = $this->member('Alice', 'Martin');

        $this->store(['member_ids' => [$member->id]])->assertRedirect(route('bo.invoicing.invoices.show', Invoice::sole()));

        $this->assertSame($member->id, Invoice::sole()->billingCustomer->member_id);
        $this->assertSame('Alice Martin', Invoice::sole()->recipient_name);
    }

    public function test_a_member_selected_twice_receives_one_invoice_and_keeps_their_billing_customer(): void
    {
        $this->invoicingAdmin();
        $member = $this->member('Alice', 'Martin');
        $customer = BillingCustomer::factory()->forMember($member)->create(['address' => 'Rue du Lac 4', 'sync_with_member' => false]);

        $this->store(['billing_customer_ids' => [$customer->id], 'member_ids' => [$member->id]])->assertSessionHasNoErrors();

        $this->assertSame($customer->id, Invoice::sole()->billing_customer_id);
        $this->assertSame('Rue du Lac 4', $customer->fresh()->address);
    }

    public function test_creates_nothing_and_names_everyone_who_cannot_be_invoiced(): void
    {
        $this->invoicingAdmin();
        $complete = $this->customer('Alice', 'Martin');
        $withoutCity = $this->customer('Bob', 'Rochat', ['city' => '']);
        $member = $this->member('Zoé', 'Abt', ['street' => null]);

        $this->store([
            'billing_customer_ids' => [$complete->id, $withoutCity->id],
            'member_ids' => [$member->id],
        ])->assertSessionHasErrors([
            'recipients' => 'Aucun brouillon n’a été créé. '
                .'Bob Rochat : la localité de facturation est manquante. '
                .'Zoé Abt : l’adresse de facturation est manquante.',
        ]);

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseMissing('billing_customers', ['member_id' => $member->id]);
    }

    public function test_rejects_missing_closed_and_anonymized_recipients(): void
    {
        $this->invoicingAdmin();
        $closed = $this->customer('Alice', 'Martin', ['closed_at' => now()]);
        $anonymized = $this->member('Bob', 'Rochat', ['anonymized_at' => now()]);

        $this->store([])->assertSessionHasErrors(['billing_customer_ids' => 'Sélectionnez au moins un client à facturer.']);
        $this->store(['billing_customer_ids' => [$closed->id]])->assertSessionHasErrors('billing_customer_ids.0');
        $this->store(['member_ids' => [$anonymized->id]])->assertSessionHasErrors('member_ids.0');

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_only_invoicing_managers_can_invoice_a_member_without_billing_customer(): void
    {
        $member = $this->member('Alice', 'Martin');
        $creator = User::factory()->create();
        $creator->givePermissionTo(['access backoffice', 'create invoices']);
        $this->actingAs($creator);

        $this->get(route('bo.invoicing.invoices.create'))->assertInertia(fn (Assert $page) => $page->has('members', 0));
        $this->store(['member_ids' => [$member->id]])->assertSessionHasErrors('member_ids');

        $this->assertDatabaseCount('billing_customers', 0);

        $this->invoicingAdmin();
        $this->get(route('bo.invoicing.invoices.create'))
            ->assertInertia(fn (Assert $page) => $page->has('members', 1)->where('members.0.name', 'Alice Martin'));
    }

    public function test_duplicating_an_invoice_prefills_its_content_without_its_customer(): void
    {
        $this->invoicingAdmin();
        $this->store(['billing_customer_ids' => [$this->customer('Alice', 'Martin')->id]]);

        $this->get(route('bo.invoicing.invoices.create', ['duplicate' => Invoice::sole()->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/Invoices/Create')
                ->where('template.type', 'one_off')
                ->where('template.subject', 'Voyage 2027')
                ->has('template.items', 2)
                ->where('template.items.0.description', 'Hôtel')
                ->where('template.items.0.unit_price', '150.00')
                ->where('template.items.1.type', 'discount')
                ->where('template.items.1.unit_price', '-30.00')
                ->missing('template.billing_customer_id')
                ->missing('template.due_date')
            );
        $this->get(route('bo.invoicing.invoices.create'))->assertInertia(fn (Assert $page) => $page->where('template', null));
        $this->get(route('bo.invoicing.invoices.create', ['duplicate' => 999999]))->assertNotFound();
    }

    public function test_a_user_who_cannot_view_invoices_cannot_duplicate_one(): void
    {
        $invoice = Invoice::factory()->create();
        $creator = User::factory()->create();
        $creator->givePermissionTo(['access backoffice', 'create invoices']);

        $this->actingAs($creator)
            ->get(route('bo.invoicing.invoices.create', ['duplicate' => $invoice->id]))
            ->assertForbidden();
    }

    public function test_the_subject_of_a_draft_can_be_changed_and_is_searched_in_the_list(): void
    {
        $this->invoicingAdmin();
        $customer = $this->customer('Alice', 'Martin');
        $this->store(['billing_customer_ids' => [$customer->id]]);
        Invoice::factory()->create(['subject' => 'Repas annuel']);
        $draft = Invoice::query()->where('subject', 'Voyage 2027')->sole();

        $this->put(route('bo.invoicing.invoices.update', $draft), [
            ...$this->content(),
            'billing_customer_id' => $customer->id,
            'delivery_method' => 'email',
            'subject' => 'Voyage à Zürich',
        ])->assertSessionHasNoErrors();

        $this->get(route('bo.invoicing.invoices.index', ['search' => 'zurich']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('invoices.data', 1)
                ->where('invoices.data.0.subject', 'Voyage à Zürich')
            );
    }

    public function test_the_subject_is_searched_in_the_delivery_queue(): void
    {
        $actor = $this->invoicingAdmin();
        $trip = $this->issueInvoice(invoiceOverrides: ['subject' => 'Voyage 2027'], actor: $actor);
        $this->issueInvoice(actor: $actor);

        $this->get(route('bo.invoicing.deliveries.email.index', ['search' => 'voyage']))
            ->assertInertia(fn (Assert $page) => $page->has('invoices.data', 1)->where('invoices.data.0.id', $trip->id));
    }

    public function test_rejects_a_subject_too_long_for_one_line(): void
    {
        $this->invoicingAdmin();

        $this->store([
            'billing_customer_ids' => [$this->customer('Alice', 'Martin')->id],
            'subject' => str_repeat('a', 61),
        ])->assertSessionHasErrors('subject');
    }

    public function test_issues_a_selection_of_drafts_in_the_order_they_were_created(): void
    {
        $this->invoicingAdmin();
        $this->store(['billing_customer_ids' => [$this->customer('Bob', 'Rochat')->id, $this->customer('Alice', 'Martin')->id]]);
        $notSelected = Invoice::factory()->create();
        $ids = Invoice::query()->where('subject', 'Voyage 2027')->orderByDesc('id')->pluck('id')->all();

        $this->issueSelection($ids)->assertSessionHas('success', '2 facture(s) émise(s).');

        $this->assertSame('2027-0001', Invoice::query()->where('recipient_name', 'Alice Martin')->sole()->invoice_number);
        $this->assertSame('2027-0002', Invoice::query()->where('recipient_name', 'Bob Rochat')->sole()->invoice_number);
        $this->assertTrue($notSelected->fresh()->isDraft());
    }

    public function test_a_draft_that_cannot_be_issued_does_not_stop_the_others(): void
    {
        $this->invoicingAdmin();
        $alice = $this->customer('Alice', 'Martin');
        $this->store(['billing_customer_ids' => [$alice->id, $this->customer('Bob', 'Rochat')->id]]);
        $alice->close();
        [$blocked, $issuable] = Invoice::query()->orderBy('id')->get()->all();

        $this->issueSelection([$blocked->id, $issuable->id])->assertSessionHas(
            'warning',
            "1 facture(s) émise(s). Alice Martin : La facture #{$blocked->id} ne peut pas être émise : le client de facturation est clôturé.",
        );

        $this->assertTrue($blocked->fresh()->isDraft());
        $this->assertSame('2027-0001', $issuable->fresh()->invoice_number);

        $this->issueSelection([$blocked->id])->assertSessionHasErrors('action');
    }

    public function test_a_pdf_failure_leaves_the_draft_and_its_number_free(): void
    {
        $this->invoicingAdmin();
        $this->store(['billing_customer_ids' => [$this->customer('Alice', 'Martin')->id]]);
        $this->mock(FinancialDocumentGenerator::class)->shouldReceive('invoice')->andThrow(new RuntimeException('dompdf'));

        $this->issueSelection([Invoice::sole()->id])->assertSessionHasErrors('action');

        $this->assertSame(InvoiceStatus::Draft, Invoice::sole()->status);
        $this->assertNull(Invoice::sole()->invoice_number);
    }

    public function test_rejects_an_empty_or_too_large_selection_and_missing_settings(): void
    {
        $this->invoicingAdmin();
        $draft = Invoice::factory()->create();

        $this->issueSelection([])->assertSessionHasErrors(['invoice_ids' => 'Sélectionnez au moins un brouillon.']);
        $this->issueSelection(range(1, 51))->assertSessionHasErrors([
            'invoice_ids' => 'Vous ne pouvez pas émettre plus de 50 factures à la fois.',
        ]);

        InvoicingSettings::query()->delete();
        $this->issueSelection([$draft->id])->assertSessionHasErrors('action');
        $this->assertTrue($draft->fresh()->isDraft());
    }

    public function test_issuing_a_selection_requires_the_permission_to_issue(): void
    {
        $draft = Invoice::factory()->create();
        $creator = User::factory()->create();
        $creator->givePermissionTo(['access backoffice', 'view invoices', 'create invoices']);

        $this->actingAs($creator);

        $this->issueSelection([$draft->id])->assertForbidden();
        $this->assertTrue($draft->fresh()->isDraft());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function customer(string $firstName, string $lastName, array $attributes = []): BillingCustomer
    {
        return BillingCustomer::factory()->create(['first_name' => $firstName, 'last_name' => $lastName, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function member(string $firstName, string $lastName, array $attributes = []): Member
    {
        return Member::factory()->create([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'street' => 'Rue du Stand 1',
            'npa' => '1175',
            'city' => 'Lavigny',
            'country' => 'CH',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function store(array $data): TestResponse
    {
        return $this->post(route('bo.invoicing.invoices.store'), [...$this->content(), ...$data]);
    }

    /**
     * @param  array<int, int>  $invoiceIds
     * @return TestResponse<Response>
     */
    private function issueSelection(array $invoiceIds): TestResponse
    {
        return $this->from(route('bo.invoicing.invoices.index'))
            ->post(route('bo.invoicing.invoices.issue-selection'), ['invoice_ids' => $invoiceIds]);
    }

    /**
     * @return array<string, mixed>
     */
    private function content(): array
    {
        return [
            'type' => 'one_off',
            'subject' => 'Voyage 2027',
            'delivery_method' => null,
            'issue_date' => '2027-01-15',
            'due_date' => '2027-02-14',
            'items' => [
                ['type' => 'product', 'description' => 'Hôtel', 'quantity' => '1', 'unit_price' => '150.00'],
                ['type' => 'discount', 'description' => 'Participation de la société', 'quantity' => '1', 'unit_price' => '-30.00'],
            ],
        ];
    }
}
