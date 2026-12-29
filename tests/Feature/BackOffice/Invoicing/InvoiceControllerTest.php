<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Actions\Customers\SyncMemberBillingCustomer;
use App\Domains\Invoicing\Actions\Invoices\CreateInvoice;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteApplication;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoicePayment;
use App\Domains\Invoicing\Models\Payment;
use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class InvoiceControllerTest extends TestCase
{
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_index_lists_invoices_with_remaining_balance(): void
    {
        $this->actingAsAdmin();
        $invoice = Invoice::factory()->create(['recipient_name' => 'Alice Martin']);

        $response = $this->get(route('bo.invoicing.invoices.index'));

        $response->assertInertia(fn (Assert $page) => $page
            ->component('backOffice/Invoicing/Invoices/Index')
            ->has('invoices.data', 1)
            ->where('invoices.data.0.id', $invoice->id)
            ->where('invoices.data.0.remaining_cents', $invoice->total_cents)
        );
    }

    public function test_create_page_is_rendered(): void
    {
        $this->actingAsAdmin();
        BillingCustomer::factory()->create();

        $this->get(route('bo.invoicing.invoices.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/Invoices/Create')
                ->has('billingCustomers', 1)
                ->has('deliveryMethods', 2)
            );
    }

    public function test_customers_to_invoice_are_sorted_by_displayed_name(): void
    {
        $this->actingAsAdmin();
        BillingCustomer::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Abt']);
        BillingCustomer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Zurcher']);

        $this->get(route('bo.invoicing.invoices.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('billingCustomers.0.name', 'Alice Zurcher')
                ->where('billingCustomers.1.name', 'Zoé Abt')
            );
    }

    public function test_creates_a_draft_invoice(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();

        $response = $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id));

        $invoice = Invoice::firstOrFail();
        $response->assertRedirect(route('bo.invoicing.invoices.show', $invoice));
        $this->assertSame('draft', $invoice->status->value);
        $this->assertNull($invoice->invoice_number);
        $this->assertSame(12000, $invoice->total_cents);
        $this->assertCount(2, $invoice->items);
    }

    public function test_a_one_off_invoice_can_be_counted_as_a_membership_fee(): void
    {
        $this->actingAsAdmin();
        $data = [...$this->creationData(BillingCustomer::factory()->create()->id), 'type' => 'membership_fee'];

        $this->post(route('bo.invoicing.invoices.store'), $data)->assertSessionHasNoErrors();

        $this->get(route('bo.invoicing.invoices.index', ['type' => 'membership_fee']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('invoices.data', 1)
                ->where('invoices.data.0.type', 'membership_fee')
            );
        $this->post(route('bo.invoicing.invoices.store'), [...$data, 'type' => 'unknown'])->assertSessionHasErrors('type');
    }

    public function test_rejects_email_delivery_when_customer_has_no_email(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Martin', 'email' => null]);

        $response = $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id));

        $response->assertSessionHasErrors([
            'recipients' => 'Aucun brouillon n’a été créé. Alice Martin : l’adresse email est manquante pour un envoi par email.',
        ]);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_rejects_issuing_an_email_invoice_when_customer_lost_their_email(): void
    {
        $admin = $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create(['email' => 'before@example.test']);
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $admin);
        $customer->update(['email' => null]);

        $response = $this->post(route('bo.invoicing.invoices.issue', $invoice));

        $response->assertSessionHasErrors([
            'action' => "La facture #{$invoice->id} ne peut pas être émise : le client n’a pas d’adresse email pour l’envoi par email.",
        ]);
        $this->assertSame('draft', $invoice->fresh()->status->value);
    }

    public function test_show_includes_financial_balance(): void
    {
        $this->actingAsAdmin();
        $invoice = Invoice::factory()->create(['total_cents' => 12000]);

        $this->get(route('bo.invoicing.invoices.show', $invoice))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/Invoices/Show')
                ->where('balance.paid_cents', 0)
                ->where('balance.credited_cents', 0)
                ->where('balance.outstanding_cents', 12000)
            );
    }

    public function test_show_sends_the_payments_and_credits_without_the_columns_the_page_does_not_use(): void
    {
        $this->actingAsAdmin();
        $treasurer = User::factory()->create(['name' => 'Claire Caissière']);
        $invoice = Invoice::factory()->create(['status' => InvoiceStatus::Issued, 'due_date' => '2027-02-14']);
        $payment = Payment::factory()->create(['created_by' => $treasurer->id, 'payment_date' => '2027-01-20']);
        InvoicePayment::factory()->for($invoice)->for($payment)->create([
            'amount_cents' => 2500,
            'reversed_at' => now(),
            'reversed_by' => $treasurer->id,
        ]);
        $creditNote = CreditNote::factory()->create(['credit_note_number' => 'AV-2027-0001']);
        CreditNoteApplication::factory()->for($invoice)->for($creditNote)->create();

        $this->get(route('bo.invoicing.invoices.show', $invoice))
            ->assertInertia(fn (Assert $page) => $page
                ->where('invoice.due_date', '2027-02-14')
                ->where('invoice.payment_allocations.0.amount', '25.00')
                ->where('invoice.payment_allocations.0.payment.payment_date', '2027-01-20')
                ->where('invoice.payment_allocations.0.payment.creator', ['id' => $treasurer->id, 'name' => 'Claire Caissière'])
                ->where('invoice.payment_allocations.0.reverser.name', 'Claire Caissière')
                ->where('invoice.credit_note_applications.0.credit_note_number', 'AV-2027-0001')
                ->missing('invoice.creditor_iban')
                ->missing('invoice.payment_reference')
            );
    }

    public function test_rejects_an_invoice_without_lines(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();

        $response = $this->post(route('bo.invoicing.invoices.store'), [
            ...$this->creationData($customer->id),
            'items' => [],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_rejects_an_invoice_with_a_negative_total(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();
        $data = $this->creationData($customer->id);
        $data['items'] = [
            ['type' => 'fee', 'description' => 'Frais', 'quantity' => '1', 'unit_price' => '10.00'],
            ['type' => 'discount', 'description' => 'Remise', 'quantity' => '1', 'unit_price' => '-20.00'],
        ];

        $response = $this->post(route('bo.invoicing.invoices.store'), $data);

        $response->assertSessionHasErrors('items');
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_rejects_an_invoice_with_discount_lines_only(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();

        $response = $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id, [
            ['type' => 'discount', 'description' => 'Remise', 'quantity' => '1', 'unit_price' => '-30.00'],
        ]));

        $response->assertSessionHasErrors(['items' => 'La facture doit contenir au moins une ligne autre qu’une remise.']);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_rejects_a_positive_discount_line(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();
        $data = $this->creationData($customer->id);
        $data['items'][1]['unit_price'] = '30.00';

        $response = $this->post(route('bo.invoicing.invoices.store'), $data);

        $response->assertSessionHasErrors('items.1.unit_price');
    }

    public function test_rejects_an_issue_date_outside_the_open_years(): void
    {
        $this->travelTo('2027-06-15');
        $actor = $this->actingAsAdmin();
        $data = $this->invoiceData(BillingCustomer::factory()->create()->id);
        $draft = app(CreateInvoice::class)->execute(InvoiceData::fromArray($data), $actor);
        $error = ['issue_date' => 'La date d’émission doit être comprise entre le 01.01.2026 et le 31.12.2028.'];

        $this->post(route('bo.invoicing.invoices.store'), [...$data, 'billing_customer_ids' => [$data['billing_customer_id']], 'issue_date' => '2019-01-15'])
            ->assertSessionHasErrors($error);
        $this->put(route('bo.invoicing.invoices.update', $draft), [...$data, 'issue_date' => '2019-01-15'])
            ->assertSessionHasErrors($error);

        $this->assertSame('2027-01-15', Invoice::sole()->issue_date->toDateString());
    }

    public function test_updates_a_draft_invoice(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();
        $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id));
        $invoice = Invoice::firstOrFail();

        $response = $this->put(route('bo.invoicing.invoices.update', $invoice), $this->invoiceData($customer->id, [
            ['type' => 'fee', 'description' => 'Nouvelle ligne', 'quantity' => '1', 'unit_price' => '200.00'],
        ]));

        $response->assertRedirect(route('bo.invoicing.invoices.show', $invoice));
        $this->assertSame(20000, $invoice->fresh()->total_cents);
    }

    public function test_issues_an_invoice(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();
        $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id));
        $invoice = Invoice::firstOrFail();

        $response = $this->post(route('bo.invoicing.invoices.issue', $invoice));

        $response->assertRedirect(route('bo.invoicing.invoices.show', $invoice));
        $invoice->refresh();
        $this->assertSame('issued', $invoice->status->value);
        $this->assertSame('2027-0001', $invoice->invoice_number);
    }

    public function test_bills_a_foreign_member_in_their_own_country(): void
    {
        $actor = $this->actingAsAdmin();
        $customer = app(SyncMemberBillingCustomer::class)->execute(Member::factory()->create(['country' => 'France']));
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);

        $this->post(route('bo.invoicing.invoices.issue', $invoice))->assertSessionHasNoErrors();

        $this->assertSame('FR', $invoice->fresh()->recipient_country);
    }

    public function test_rejects_issuing_an_invoice_when_the_member_country_is_unknown(): void
    {
        $actor = $this->actingAsAdmin();
        $customer = app(SyncMemberBillingCustomer::class)->execute(Member::factory()->create(['country' => 'Atlantide']));
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);

        $this->post(route('bo.invoicing.invoices.issue', $invoice))->assertSessionHasErrors([
            'action' => "La facture #{$invoice->id} ne peut pas être émise : le pays de facturation est manquant ou n’est pas reconnu.",
        ]);

        $this->assertTrue($invoice->fresh()->isDraft());
    }

    public function test_rejects_editing_an_issued_invoice(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();
        $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id));
        $invoice = Invoice::firstOrFail();
        $this->post(route('bo.invoicing.invoices.issue', $invoice));

        $this->put(route('bo.invoicing.invoices.update', $invoice), $this->invoiceData($customer->id))
            ->assertForbidden();
    }

    public function test_cancels_an_issued_invoice_with_reason(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();
        $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id));
        $invoice = Invoice::firstOrFail();
        $this->post(route('bo.invoicing.invoices.issue', $invoice));
        $number = $invoice->fresh()->invoice_number;

        $response = $this->post(route('bo.invoicing.invoices.cancel', $invoice), ['reason' => 'Client parti']);

        $response->assertRedirect(route('bo.invoicing.invoices.show', $invoice));
        $invoice->refresh();
        $this->assertSame('cancelled', $invoice->status->value);
        $this->assertSame($number, $invoice->invoice_number);
        $this->assertSame('Client parti', $invoice->cancellation_reason);
        $this->get(route('bo.invoicing.invoices.show', $invoice))
            ->assertInertia(fn (Assert $page) => $page->where('balance.outstanding_cents', 0));
    }

    public function test_rejects_cancellation_without_reason(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();
        $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id));
        $invoice = Invoice::firstOrFail();
        $this->post(route('bo.invoicing.invoices.issue', $invoice));

        $this->post(route('bo.invoicing.invoices.cancel', $invoice), ['reason' => ''])
            ->assertSessionHasErrors('reason');
    }

    public function test_deletes_a_draft_invoice(): void
    {
        $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create();
        $this->post(route('bo.invoicing.invoices.store'), $this->creationData($customer->id));
        $invoice = Invoice::firstOrFail();

        $this->delete(route('bo.invoicing.invoices.destroy', $invoice))
            ->assertRedirect(route('bo.invoicing.invoices.index'));

        $this->assertModelMissing($invoice);
    }

    public function test_deleting_from_the_list_keeps_the_page_and_filters(): void
    {
        $this->actingAsAdmin();
        Invoice::factory()->count(21)->create();
        $listUrl = route('bo.invoicing.invoices.index', ['page' => 2, 'status' => 'draft']);

        $this->from($listUrl)
            ->delete(route('bo.invoicing.invoices.destroy', Invoice::query()->oldest('id')->firstOrFail()))
            ->assertRedirect($listUrl);

        $this->get($listUrl)->assertInertia(fn (Assert $page) => $page
            ->where('invoices.current_page', 1)
            ->has('invoices.data', 20)
            ->where('filters.status', 'draft')
        );
    }

    public function test_previews_invoice_totals_with_server_calculation(): void
    {
        $this->actingAsAdmin();

        $response = $this->postJson(route('bo.invoicing.invoices.preview'), [
            'items' => $this->invoiceData(1)['items'],
        ]);

        $response->assertOk()
            ->assertJson([
                'subtotal_cents' => 15000,
                'discounts_cents' => -3000,
                'total_cents' => 12000,
                'total' => '120.00',
            ]);
    }

    public function test_view_only_user_cannot_create_or_edit_invoices(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['access backoffice', 'view invoices']);
        $invoice = Invoice::factory()->create();

        $this->actingAs($viewer)
            ->get(route('bo.invoicing.invoices.index'))
            ->assertOk();

        $this->actingAs($viewer)
            ->get(route('bo.invoicing.invoices.create'))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->get(route('bo.invoicing.invoices.edit', $invoice))
            ->assertForbidden();
    }

    public function test_a_fully_discounted_invoice_is_paid_once_issued_and_can_still_be_cancelled(): void
    {
        $actor = $this->actingAsAdmin();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData(BillingCustomer::factory()->create()->id, [
            ['type' => 'fee', 'description' => 'Cotisation', 'quantity' => '1', 'unit_price' => '150.00'],
            ['type' => 'discount', 'description' => 'Exonération', 'quantity' => '1', 'unit_price' => '-150.00'],
        ])), $actor);

        $this->post(route('bo.invoicing.invoices.issue', $invoice))->assertSessionHasNoErrors();

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);

        $this->post(route('bo.invoicing.invoices.cancel', $invoice), ['reason' => 'Erreur de saisie'])
            ->assertSessionHasNoErrors();

        $this->assertSame(InvoiceStatus::Cancelled, $invoice->fresh()->status);
    }

    public function test_rejects_issuing_an_invoice_whose_address_does_not_fit_the_qr_bill(): void
    {
        $actor = $this->actingAsAdmin();
        $customer = BillingCustomer::factory()->create(['address' => '', 'city' => str_repeat('a', 36)]);
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);

        $this->post(route('bo.invoicing.invoices.issue', $invoice))->assertSessionHasErrors([
            'action' => "La facture #{$invoice->id} ne peut pas être émise : l’adresse de facturation est manquante. La localité de facturation dépasse 35 caractères.",
        ]);

        $this->assertTrue($invoice->fresh()->isDraft());
    }

    public function test_rejects_editing_a_campaign_draft(): void
    {
        $actor = $this->actingAsAdmin();
        $campaign = MembershipFeeCampaign::factory()->create(['name' => 'Cotisations 2027']);
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor, $campaign);

        $this->get(route('bo.invoicing.invoices.show', $invoice))
            ->assertInertia(fn (Assert $page) => $page
                ->where('source.label', 'Campagne de cotisations « Cotisations 2027 »')
                ->where('source.url', route('bo.invoicing.membership-fee-campaigns.show', $campaign))
            );

        $this->get(route('bo.invoicing.invoices.edit', $invoice))->assertForbidden();
        $this->put(route('bo.invoicing.invoices.update', $invoice), $this->invoiceData($customer->id, [
            ['type' => 'fee', 'description' => 'Cotisation', 'quantity' => '1', 'unit_price' => '10.00'],
        ]))->assertForbidden();

        $this->assertSame(12000, $invoice->fresh()->total_cents);
    }

    /**
     * The creation form invoices a list of customers.
     *
     * @param  array<int, array<string, mixed>>|null  $items
     * @return array<string, mixed>
     */
    private function creationData(int $customerId, ?array $items = null): array
    {
        $data = $this->invoiceData($customerId, $items);
        unset($data['billing_customer_id']);

        return [...$data, 'billing_customer_ids' => [$customerId]];
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        return $admin;
    }

    /**
     * @param  array<int, array<string, mixed>>|null  $items
     * @return array<string, mixed>
     */
    private function invoiceData(int $customerId, ?array $items = null): array
    {
        return [
            'billing_customer_id' => $customerId,
            'delivery_method' => 'email',
            'issue_date' => '2027-01-15',
            'due_date' => '2027-02-14',
            'items' => $items ?? [
                ['type' => 'fee', 'description' => 'Cotisation', 'quantity' => '1', 'unit_price' => '150.00'],
                ['type' => 'discount', 'description' => 'Remise', 'quantity' => '1', 'unit_price' => '-30.00'],
            ],
        ];
    }
}
