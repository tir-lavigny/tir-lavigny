<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Actions\CreditNotes\CreateCreditNote;
use App\Domains\Invoicing\Actions\CreditNotes\IssueCreditNote;
use App\Domains\Invoicing\Actions\CreditNotes\ReverseCreditNoteApplication;
use App\Domains\Invoicing\Actions\Invoices\CreateInvoice;
use App\Domains\Invoicing\Actions\Invoices\IssueInvoice;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Enums\CreditNoteStatus;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Services\CreditNoteBalanceCalculator;
use App\Domains\Invoicing\Services\CustomerAccountLedger;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class CreditNoteOperationsControllerTest extends TestCase
{
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_applies_credit_to_another_invoice_of_the_same_customer(): void
    {
        $this->actingAsAdmin();
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoiceA = $this->issuedInvoice($customer, $actor, '100.00');
        $invoiceB = $this->issuedInvoice($customer, $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoiceA, $actor, '50.00');
        $this->reverseAutoApplication($creditNote, $actor);

        $response = $this->post(route('bo.invoicing.credit-notes.apply', $creditNote), [
            'invoice_id' => $invoiceB->id,
            'amount' => '50.00',
        ]);

        $response->assertSessionHas('success');
        $this->assertSame(5000, (int) $invoiceB->fresh()->creditNoteApplications()->sum('amount_cents'));
    }

    public function test_rejects_application_to_another_customers_invoice(): void
    {
        $this->actingAsAdmin();
        $actor = User::factory()->create();
        $customerA = BillingCustomer::factory()->create();
        $customerB = BillingCustomer::factory()->create();
        $invoiceA = $this->issuedInvoice($customerA, $actor, '100.00');
        $invoiceB = $this->issuedInvoice($customerB, $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoiceA, $actor, '50.00');
        $this->reverseAutoApplication($creditNote, $actor);

        $this->post(route('bo.invoicing.credit-notes.apply', $creditNote), [
            'invoice_id' => $invoiceB->id,
            'amount' => '50.00',
        ])->assertSessionHasErrors([
            'amount' => "Opération impossible sur l’avoir {$creditNote->fresh()->credit_note_number} : les factures appartiennent à des clients différents.",
        ]);

        $this->assertSame(0, (int) $invoiceB->fresh()->creditNoteApplications()->sum('amount_cents'));
    }

    public function test_records_a_refund(): void
    {
        $this->actingAsAdmin();
        $actor = User::factory()->create();
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoice, $actor, '50.00');
        $this->reverseAutoApplication($creditNote, $actor);

        $this->post(route('bo.invoicing.credit-notes.refund', $creditNote), [
            'amount' => '30.00',
            'refund_date' => '2027-02-01',
            'payment_method' => 'bank_transfer',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');

        $this->assertSame(3000, (int) $creditNote->fresh()->refunds()->sum('amount_cents'));
    }

    public function test_submitting_the_same_refund_twice_records_it_once(): void
    {
        $creditNote = $this->refundableCreditNote($this->actingAsAdmin());
        $refund = [
            'amount' => '20.00',
            'refund_date' => '2027-02-01',
            'payment_method' => 'bank_transfer',
            'idempotency_key' => (string) Str::uuid(),
        ];

        $this->post(route('bo.invoicing.credit-notes.refund', $creditNote), $refund)->assertSessionHas('success');
        $this->post(route('bo.invoicing.credit-notes.refund', $creditNote), $refund)->assertSessionHas('success');
        $this->post(route('bo.invoicing.credit-notes.refund', $creditNote), [...$refund, 'amount' => '10.00'])
            ->assertSessionHasErrors('amount');

        $this->assertSame(2000, $creditNote->refunds()->sole()->amount_cents);
    }

    public function test_reversing_a_refund_restores_the_available_credit(): void
    {
        $admin = $this->actingAsAdmin();
        $creditNote = $this->refundableCreditNote($admin);
        $this->post(route('bo.invoicing.credit-notes.refund', $creditNote), [
            'amount' => '50.00',
            'refund_date' => '2027-02-01',
            'payment_method' => 'bank_transfer',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $refund = $creditNote->refunds()->sole();
        $this->assertSame(CreditNoteStatus::FullyUsed, $creditNote->fresh()->status);

        $this->post(route('bo.invoicing.credit-note-refunds.reverse', $refund), ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->post(route('bo.invoicing.credit-note-refunds.reverse', $refund), ['reason' => 'Mauvais client'])
            ->assertSessionHas('success');
        $this->post(route('bo.invoicing.credit-note-refunds.reverse', $refund), ['reason' => 'Encore'])
            ->assertSessionHasNoErrors();

        $refund->refresh();
        $this->assertSame('Mauvais client', $refund->reversal_reason);
        $this->assertSame($admin->id, $refund->reversed_by);
        $this->assertSame(CreditNoteStatus::Issued, $creditNote->fresh()->status);
        $this->assertSame(5000, app(CreditNoteBalanceCalculator::class)->availableCents($creditNote));
        $this->assertSame(5000, app(CustomerAccountLedger::class)->availableCreditCents($creditNote));
    }

    public function test_deletes_a_draft_reversal_document_but_not_an_issued_one(): void
    {
        $creditNote = $this->refundableCreditNote($this->actingAsAdmin());
        $data = [
            'reason' => 'Correction',
            'issue_date' => '2027-03-01',
            'items' => [['description' => 'Annulation', 'amount' => '20.00']],
        ];
        $this->post(route('bo.invoicing.credit-notes.reversals.store', $creditNote), $data);
        $draft = CreditNoteReversal::sole();

        $this->delete(route('bo.invoicing.credit-note-reversals.destroy', $draft))->assertSessionHas('success');

        $this->assertModelMissing($draft);

        $this->post(route('bo.invoicing.credit-notes.reversals.store', $creditNote), $data);
        $issued = CreditNoteReversal::sole();
        $this->post(route('bo.invoicing.credit-note-reversals.issue', $issued));

        $this->delete(route('bo.invoicing.credit-note-reversals.destroy', $issued))->assertSessionHasErrors('action');

        $this->assertModelExists($issued);
    }

    public function test_creates_and_issues_a_reversal_document(): void
    {
        $this->actingAsAdmin();
        $actor = User::factory()->create();
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoice, $actor, '50.00');
        $this->reverseAutoApplication($creditNote, $actor);

        $this->post(route('bo.invoicing.credit-notes.reversals.store', $creditNote), [
            'reason' => 'Correction',
            'issue_date' => '2027-03-01',
            'items' => [
                ['description' => 'Annulation partielle', 'amount' => '20.00'],
            ],
        ])->assertRedirect(route('bo.invoicing.credit-notes.show', $creditNote))
            ->assertSessionHas('success');

        $reversal = CreditNoteReversal::firstOrFail();

        $this->post(route('bo.invoicing.credit-note-reversals.issue', $reversal))
            ->assertSessionHas('success');

        $this->assertSame('CNR-2027-0001', $reversal->fresh()->credit_note_reversal_number);
    }

    public function test_rejects_a_reversal_with_a_foreign_line_or_a_date_outside_the_open_years(): void
    {
        $this->travelTo('2027-06-15');
        $admin = $this->actingAsAdmin();
        $creditNote = $this->refundableCreditNote($admin);
        $foreignItem = $this->refundableCreditNote($admin)->items->sole();

        $this->post(route('bo.invoicing.credit-notes.reversals.store', $creditNote), [
            'reason' => 'Correction',
            'issue_date' => '2019-03-01',
            'items' => [['credit_note_item_id' => $foreignItem->id, 'description' => 'Annulation', 'amount' => '20.00']],
        ])->assertSessionHasErrors([
            'issue_date' => 'La date d’émission doit être comprise entre le 01.01.2026 et le 31.12.2028.',
            'items.0.credit_note_item_id' => 'La ligne d’origine n’appartient pas à l’avoir annulé.',
        ]);

        $this->assertDatabaseCount('credit_note_reversals', 0);
    }

    public function test_refuses_to_issue_a_reversal_dated_outside_the_open_years(): void
    {
        $this->travelTo('2027-06-15');
        $creditNote = $this->refundableCreditNote($this->actingAsAdmin());
        $this->post(route('bo.invoicing.credit-notes.reversals.store', $creditNote), [
            'reason' => 'Correction',
            'issue_date' => '2027-03-01',
            'items' => [['description' => 'Annulation', 'amount' => '20.00']],
        ]);
        $reversal = CreditNoteReversal::sole();
        $this->travelTo('2029-01-01');

        $this->post(route('bo.invoicing.credit-note-reversals.issue', $reversal))->assertSessionHasErrors();

        $this->assertSame('draft', $reversal->fresh()->status->value);
        $this->assertNull($reversal->fresh()->credit_note_reversal_number);
    }

    public function test_rejects_a_refund_above_the_available_credit(): void
    {
        $this->actingAsAdmin();
        $actor = User::factory()->create();
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoice, $actor, '50.00');
        $this->reverseAutoApplication($creditNote, $actor);

        $this->post(route('bo.invoicing.credit-notes.refund', $creditNote), [
            'amount' => '60.00',
            'refund_date' => '2027-02-01',
            'payment_method' => 'bank_transfer',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, $creditNote->fresh()->refunds()->count());
    }

    public function test_rejects_a_reversal_when_credit_note_is_fully_used(): void
    {
        $this->actingAsAdmin();
        $actor = User::factory()->create();
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoice, $actor, '100.00');

        $this->post(route('bo.invoicing.credit-notes.reversals.store', $creditNote), [
            'reason' => 'Correction',
            'items' => [['description' => 'Annulation', 'amount' => '10.00']],
        ])->assertSessionHasErrors('items');

        $this->assertDatabaseCount('credit_note_reversals', 0);
    }

    public function test_allows_reversal_of_remaining_credit_after_refund(): void
    {
        $this->actingAsAdmin();
        $actor = User::factory()->create();
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '50.00');
        $creditNote = $this->issuedCreditNote($invoice, $actor, '50.00');
        $this->reverseAutoApplication($creditNote, $actor);

        $this->post(route('bo.invoicing.credit-notes.refund', $creditNote), [
            'amount' => '46.00',
            'refund_date' => '2027-02-01',
            'payment_method' => 'cash',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertSessionHas('success');

        $this->post(route('bo.invoicing.credit-notes.reversals.store', $creditNote), [
            'reason' => 'Solde',
            'issue_date' => '2027-03-01',
            'items' => [['description' => 'Solde', 'amount' => '4.00']],
        ])->assertSessionHas('success');

        $reversal = CreditNoteReversal::firstOrFail();

        $this->post(route('bo.invoicing.credit-note-reversals.issue', $reversal))
            ->assertSessionHas('success');

        $this->assertSame('CNR-2027-0001', $reversal->fresh()->credit_note_reversal_number);
    }

    public function test_refuses_to_issue_a_draft_credit_note_once_the_invoice_is_cancelled(): void
    {
        $actor = $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '100.00');
        $creditNote = $this->draftCreditNote($invoice, $actor, '100.00');
        $this->post(route('bo.invoicing.invoices.cancel', $invoice), ['reason' => 'Erreur'])
            ->assertSessionHasNoErrors();

        $this->post(route('bo.invoicing.credit-notes.issue', $creditNote))
            ->assertSessionHasErrors([
                'action' => "L’avoir #{$creditNote->id} ne peut pas être émis : la facture d’origine n’est pas émise ou a été annulée.",
            ]);

        $this->assertTrue($creditNote->fresh()->isDraft());
        $this->assertDatabaseCount('credit_note_applications', 0);
    }

    public function test_refuses_to_cancel_an_invoice_with_remaining_credit(): void
    {
        $actor = $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoice, $actor, '100.00');
        $this->reverseAutoApplication($creditNote, $actor);

        $this->post(route('bo.invoicing.invoices.cancel', $invoice), ['reason' => 'Erreur'])
            ->assertSessionHasErrors([
                'action' => "La facture {$invoice->invoice_number} ne peut pas être annulée : un avoir émis sur cette facture doit d’abord être entièrement annulé.",
            ]);

        $this->assertTrue($invoice->fresh()->isIssued());
    }

    public function test_cancels_an_invoice_whose_credit_note_is_fully_reversed(): void
    {
        $actor = $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoice, $actor, '50.00');
        $this->reverseAutoApplication($creditNote, $actor);
        $this->post(route('bo.invoicing.credit-notes.reversals.store', $creditNote), [
            'reason' => 'Correction',
            'issue_date' => '2027-03-01',
            'items' => [['description' => 'Annulation', 'amount' => '50.00']],
        ]);
        $this->post(route('bo.invoicing.credit-note-reversals.issue', CreditNoteReversal::firstOrFail()));

        $this->post(route('bo.invoicing.invoices.cancel', $invoice), ['reason' => 'Erreur'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($invoice->fresh()->isCancelled());
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        return $admin;
    }

    private function refundableCreditNote(User $actor): CreditNote
    {
        $invoice = $this->issuedInvoice(BillingCustomer::factory()->create(), $actor, '100.00');
        $creditNote = $this->issuedCreditNote($invoice, $actor, '50.00');
        $this->reverseAutoApplication($creditNote, $actor);

        return $creditNote;
    }

    private function issuedInvoice(BillingCustomer $customer, User $actor, string $amount): Invoice
    {
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray([
            'billing_customer_id' => $customer->id,
            'delivery_method' => 'email',
            'issue_date' => '2027-01-15',
            'due_date' => '2027-02-14',
            'items' => [
                ['type' => 'fee', 'description' => 'Prestation', 'quantity' => '1', 'unit_price' => $amount],
            ],
        ]), $actor);

        return app(IssueInvoice::class)->execute($invoice, $actor);
    }

    private function issuedCreditNote(Invoice $invoice, User $actor, string $amount): CreditNote
    {
        return app(IssueCreditNote::class)->execute($this->draftCreditNote($invoice, $actor, $amount), $actor);
    }

    private function draftCreditNote(Invoice $invoice, User $actor, string $amount): CreditNote
    {
        return app(CreateCreditNote::class)->execute([
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [['description' => 'Avoir', 'quantity' => '1', 'unit_price' => $amount]],
        ], $actor);
    }

    private function reverseAutoApplication(CreditNote $creditNote, User $actor): void
    {
        $application = $creditNote->applications()->firstOrFail();

        app(ReverseCreditNoteApplication::class)->execute(
            $application,
            $application->amount_cents,
            'Recredit',
            $actor,
        );
    }
}
