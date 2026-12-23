<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Actions\Payments\AllocatePayment;
use App\Domains\Invoicing\Actions\Payments\RegisterPayment;
use App\Domains\Invoicing\Actions\Payments\ReversePaymentAllocation;
use App\Domains\Invoicing\Data\PaymentData;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\Invoicing\Enums\PaymentMethod;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoicePayment;
use App\Domains\Invoicing\Models\Payment;
use App\Domains\Invoicing\Services\InvoiceBalanceCalculator;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\IssuesInvoices;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class PaymentControllerTest extends TestCase
{
    use IssuesInvoices;
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actor = $this->invoicingAdmin();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_payment_index_lists_allocated_and_unallocated_amounts(): void
    {
        $payment = Payment::factory()->create(['amount_cents' => 10000, 'payment_date' => '2027-02-20']);
        $invoice = Invoice::factory()->create(['status' => 'issued']);
        InvoicePayment::factory()->create([
            'payment_id' => $payment->id,
            'invoice_id' => $invoice->id,
            'amount_cents' => 4000,
        ]);

        $this->get(route('bo.invoicing.payments.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/Payments/Index')
                ->has('payments.data', 1)
                ->where('payments.data.0.allocated_cents', 4000)
                ->where('payments.data.0.unallocated_cents', 6000)
            );
    }

    public function test_payment_index_filters_by_allocation_status(): void
    {
        $invoice = Invoice::factory()->create(['status' => 'issued', 'total_cents' => 10000]);
        $unallocated = Payment::factory()->create(['amount_cents' => 10000, 'payment_date' => '2027-02-20']);
        $partial = Payment::factory()->create(['amount_cents' => 10000, 'payment_date' => '2027-02-21']);
        $full = Payment::factory()->create(['amount_cents' => 10000, 'payment_date' => '2027-02-22']);
        Payment::factory()->create([
            'amount_cents' => 10000,
            'payment_date' => '2027-02-23',
            'voided_at' => now(),
            'void_reason' => 'Erreur',
        ]);

        InvoicePayment::factory()->create(['payment_id' => $partial->id, 'invoice_id' => $invoice->id, 'amount_cents' => 4000]);
        InvoicePayment::factory()->create(['payment_id' => $full->id, 'invoice_id' => $invoice->id, 'amount_cents' => 10000]);

        $this->get(route('bo.invoicing.payments.index', ['allocation_status' => 'unallocated']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments.data', 1)
                ->where('payments.data.0.id', $unallocated->id)
            );

        $this->get(route('bo.invoicing.payments.index', ['allocation_status' => 'partially_allocated']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments.data', 1)
                ->where('payments.data.0.id', $partial->id)
            );

        $this->get(route('bo.invoicing.payments.index', ['allocation_status' => 'fully_allocated']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments.data', 1)
                ->where('payments.data.0.id', $full->id)
            );
    }

    public function test_payment_create_page_renders(): void
    {
        $this->get(route('bo.invoicing.payments.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/Payments/Create')
                ->has('methods')
                ->has('idempotencyKey')
            );
    }

    public function test_registers_an_unallocated_payment(): void
    {
        $response = $this->post(route('bo.invoicing.payments.store'), $this->paymentData(10000));

        $payment = Payment::sole();

        $response->assertRedirect(route('bo.invoicing.payments.show', $payment));
        $this->assertSame(10000, $payment->amount_cents);
        $this->assertSame(PaymentMethod::BankTransfer, $payment->method);
        $this->assertSame(0, InvoicePayment::count());
    }

    public function test_a_payment_can_be_assigned_to_a_customer_later(): void
    {
        $customer = BillingCustomer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Martin']);
        $this->post(route('bo.invoicing.payments.store'), $this->paymentData(10000))->assertSessionHasNoErrors();
        $payment = Payment::sole();
        $this->assertNull($payment->billing_customer_id);

        $this->put(route('bo.invoicing.payments.update', $payment), [
            ...$this->paymentData(10000),
            'billing_customer_id' => $customer->id,
        ])->assertSessionHasNoErrors();

        $this->get(route('bo.invoicing.payments.show', $payment))
            ->assertInertia(fn (Assert $page) => $page
                ->where('payment.billing_customer.id', $customer->id)
                ->where('auditLogs.0.changes', [['label' => 'Client', 'old' => '—', 'new' => 'Alice Martin']])
            );
    }

    public function test_rejects_a_payment_for_an_unknown_customer(): void
    {
        $this->post(route('bo.invoicing.payments.store'), [...$this->paymentData(10000), 'billing_customer_id' => 999])
            ->assertSessionHasErrors(['billing_customer_id' => 'Le client de facturation est introuvable.']);

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_customers_of_a_payment_are_sorted_by_displayed_name(): void
    {
        BillingCustomer::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Abt']);
        BillingCustomer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Zurcher']);

        $this->get(route('bo.invoicing.payments.create'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('billingCustomers.0.name', 'Alice Zurcher')
                ->where('billingCustomers.1.name', 'Zoé Abt')
            );
    }

    public function test_payment_index_finds_a_customer_by_their_full_name(): void
    {
        $zoe = BillingCustomer::factory()->create(['first_name' => 'Zoé', 'last_name' => 'Martin']);
        $payment = Payment::factory()->for($zoe)->create();
        $bob = BillingCustomer::factory()->create(['first_name' => 'Bob', 'last_name' => 'Martin']);
        Payment::factory()->for($bob)->create();

        $this->get(route('bo.invoicing.payments.index', ['search' => 'zoe martin']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments.data', 1)
                ->where('payments.data.0.id', $payment->id)
            );
    }

    public function test_payment_index_searches_by_customer(): void
    {
        $customer = BillingCustomer::factory()->create(['first_name' => 'Alice', 'last_name' => 'Martin']);
        $payment = Payment::factory()->for($customer)->create();
        Payment::factory()->create();

        $this->get(route('bo.invoicing.payments.index', ['search' => 'Martin']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('payments.data', 1)
                ->where('payments.data.0.id', $payment->id)
                ->where('payments.data.0.billing_customer.id', $customer->id)
            );
    }

    public function test_a_payment_lists_the_invoices_of_its_customer_first_and_can_pay_the_others(): void
    {
        $other = $this->issueInvoice(actor: $this->actor, invoiceOverrides: ['due_date' => '2027-02-01']);
        $own = $this->issueInvoice(actor: $this->actor, invoiceOverrides: ['due_date' => '2027-02-28']);
        $payment = Payment::factory()->create(['amount_cents' => 30000, 'billing_customer_id' => $own->billing_customer_id]);

        $this->get(route('bo.invoicing.payments.show', $payment))
            ->assertInertia(fn (Assert $page) => $page
                ->where('allocatableInvoices.0.id', $own->id)
                ->where('allocatableInvoices.1.id', $other->id)
            );
        $this->post(route('bo.invoicing.payments.allocations.store', $payment), [
            'invoice_id' => $other->id,
            'amount' => '150.00',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(InvoiceStatus::Paid, $other->fresh()->status);
    }

    public function test_reports_a_form_submitted_again_with_other_data(): void
    {
        $data = $this->paymentData(10000);
        $this->post(route('bo.invoicing.payments.store'), $data)->assertSessionHasNoErrors();

        $this->post(route('bo.invoicing.payments.store'), [...$data, 'amount' => '25.00'])
            ->assertSessionHasErrors([
                'action' => 'Cette demande a déjà été traitée avec des données différentes. Rechargez la page.',
            ]);

        $this->assertSame(10000, Payment::sole()->amount_cents);
    }

    public function test_registers_and_allocates_payment_from_invoice(): void
    {
        $invoice = $this->issueInvoice(actor: $this->actor);

        $response = $this->post(route('bo.invoicing.invoices.payments.store', $invoice), $this->paymentData(5000));

        $response->assertRedirect(route('bo.invoicing.invoices.show', $invoice));
        $payment = Payment::sole();
        $invoice->refresh();

        $this->assertSame(1, $payment->allocations()->count());
        $this->assertSame($invoice->billing_customer_id, $payment->billing_customer_id);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertSame(5000, app(InvoiceBalanceCalculator::class)->paidCents($invoice));
    }

    public function test_invoice_payment_over_outstanding_rolls_back(): void
    {
        $invoice = $this->issueInvoice(actor: $this->actor);

        $this->post(route('bo.invoicing.invoices.payments.store', $invoice), $this->paymentData(20000))
            ->assertSessionHasErrors('action');

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    public function test_payment_show_page_renders(): void
    {
        $payment = Payment::factory()->create(['amount_cents' => 10000, 'payment_date' => '2027-02-20']);

        $this->get(route('bo.invoicing.payments.show', $payment))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/Payments/Show')
                ->where('allocatedCents', 0)
                ->where('availableCents', 10000)
                ->has('allocatableInvoices')
            );
    }

    public function test_allocates_payment_from_payment_page(): void
    {
        $payment = Payment::factory()->create(['amount_cents' => 10000, 'payment_date' => '2027-02-20']);
        $invoice = $this->issueInvoice(actor: $this->actor);

        $this->post(route('bo.invoicing.payments.allocations.store', $payment), [
            'invoice_id' => $invoice->id,
            'amount' => '50.00',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasNoErrors();

        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->fresh()->status);
        $this->assertSame(5000, app(InvoiceBalanceCalculator::class)->paidCents($invoice->fresh()));
    }

    public function test_reverses_allocation_from_payment_page(): void
    {
        $invoice = $this->issueInvoice(actor: $this->actor);
        $payment = $this->registerPayment(10000);
        $allocation = app(AllocatePayment::class)->execute($payment, $invoice, 10000, $this->actor);

        $this->post(route('bo.invoicing.payments.allocations.reverse', $allocation), [
            'reason' => 'Mauvais montant',
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($allocation->fresh()->reversed_at);
        $this->assertSame(InvoiceStatus::Issued, $invoice->fresh()->status);
    }

    public function test_updates_payment_metadata_and_amount_without_allocation(): void
    {
        $payment = Payment::factory()->create([
            'amount_cents' => 10000,
            'payment_date' => '2027-02-20',
            'method' => PaymentMethod::Cash,
        ]);

        $this->put(route('bo.invoicing.payments.update', $payment), [
            'amount' => '120.00',
            'payment_date' => '2027-02-21',
            'method' => PaymentMethod::Card->value,
            'reference' => 'Corrigé',
            'notes' => 'Correction',
        ])->assertRedirect(route('bo.invoicing.payments.show', $payment));

        $payment->refresh();
        $this->assertSame(12000, $payment->amount_cents);
        $this->assertSame(PaymentMethod::Card, $payment->method);
        $this->assertSame('Corrigé', $payment->reference);
    }

    public function test_voids_unallocated_payment(): void
    {
        $payment = Payment::factory()->create(['amount_cents' => 10000, 'payment_date' => '2027-02-20']);

        $this->post(route('bo.invoicing.payments.void', $payment), ['reason' => 'Erreur de saisie'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($payment->fresh()->voided_at);
        $this->assertSame('Erreur de saisie', $payment->fresh()->void_reason);
    }

    public function test_invoice_show_includes_payment_history_and_days_overdue(): void
    {
        Carbon::setTestNow('2027-03-01 12:00:00');
        $invoice = $this->issueInvoice(actor: $this->actor);
        $payment = $this->registerPayment(5000);
        app(AllocatePayment::class)->execute($payment, $invoice, 5000, $this->actor);

        $this->get(route('bo.invoicing.invoices.show', $invoice))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/Invoices/Show')
                ->has('invoice.payment_allocations', 1)
                ->where('balance.days_overdue', 15)
            );
    }

    public function test_invoice_index_ignores_reversed_allocations(): void
    {
        Carbon::setTestNow('2027-03-01 12:00:00');
        $invoice = $this->issueInvoice(actor: $this->actor);
        $payment = $this->registerPayment(15000);
        $allocation = app(AllocatePayment::class)->execute($payment, $invoice, 15000, $this->actor);
        app(ReversePaymentAllocation::class)->execute($allocation, 'Mauvais montant', $this->actor);

        $this->get(route('bo.invoicing.invoices.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/Invoices/Index')
                ->where('invoices.data.0.id', $invoice->id)
                ->where('invoices.data.0.status', InvoiceStatus::Issued->value)
                ->where('invoices.data.0.paid_cents', 0)
                ->where('invoices.data.0.remaining_cents', 15000)
                ->where('invoices.data.0.days_overdue', 15)
            );
    }

    public function test_view_only_user_cannot_register_or_allocate_payment(): void
    {
        $invoice = $this->issueInvoice(actor: $this->actor);
        $payment = Payment::factory()->create();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['access backoffice', 'view payments']);

        $this->actingAs($viewer)
            ->get(route('bo.invoicing.payments.index'))
            ->assertOk();

        $this->actingAs($viewer)
            ->get(route('bo.invoicing.payments.show', $payment))
            ->assertInertia(fn (Assert $page) => $page->has('allocatableInvoices', 0));

        $this->actingAs($viewer)
            ->get(route('bo.invoicing.payments.create'))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('bo.invoicing.invoices.payments.store', $invoice), $this->paymentData(1000))
            ->assertForbidden();

        $this->actingAs($viewer)
            ->post(route('bo.invoicing.payments.allocations.store', $payment), [
                'invoice_id' => $invoice->id,
                'amount' => '10.00',
                'idempotency_key' => (string) Str::uuid(),
            ])
            ->assertForbidden();
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentData(int $amountCents, ?string $key = null): array
    {
        return [
            'amount' => (string) ($amountCents / 100),
            'payment_date' => '2027-02-20',
            'method' => PaymentMethod::BankTransfer->value,
            'reference' => 'PAY-001',
            'notes' => null,
            'idempotency_key' => $key ?? (string) Str::uuid(),
        ];
    }

    private function registerPayment(int $amountCents): Payment
    {
        return app(RegisterPayment::class)->execute(
            new PaymentData($amountCents, PaymentMethod::BankTransfer, CarbonImmutable::parse('2027-02-20')),
            (string) Str::uuid(),
            $this->actor,
        );
    }
}
