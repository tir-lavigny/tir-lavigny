<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Actions\Invoices\CreateInvoice;
use App\Domains\Invoicing\Actions\Invoices\IssueInvoice;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoiceItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class CreditNoteControllerTest extends TestCase
{
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_create_page_is_rendered_from_an_issued_invoice(): void
    {
        $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(10000);

        $this->get(route('bo.invoicing.credit-notes.create', ['invoice_id' => $invoice->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('backOffice/Invoicing/CreditNotes/Create')
                ->where('invoice.id', $invoice->id)
                ->where('remainingCreditableCents', 10000)
            );
    }

    public function test_creates_a_credit_note_draft(): void
    {
        $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(10000);

        $response = $this->post(route('bo.invoicing.credit-notes.store'), [
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [
                ['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '40.00'],
            ],
        ]);

        $creditNote = CreditNote::firstOrFail();

        $response->assertRedirect(route('bo.invoicing.credit-notes.show', $creditNote));
        $this->assertSame('draft', $creditNote->status->value);
        $this->assertSame(4000, $creditNote->total_cents);
        $this->assertCount(1, $creditNote->items);
    }

    public function test_refuses_a_credit_note_for_a_draft_invoice(): void
    {
        $this->actingAsAdmin();
        $invoice = Invoice::factory()->create(['total_cents' => 10000]);

        $this->post(route('bo.invoicing.credit-notes.store'), [
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'items' => [
                ['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '40.00'],
            ],
        ])->assertRedirect()
            ->assertSessionHasErrors(['action' => 'Un avoir ne peut être créé que pour une facture émise.']);

        $this->assertDatabaseCount('credit_notes', 0);
    }

    public function test_rejects_a_credit_note_above_the_remaining_creditable_amount(): void
    {
        $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(10000);

        $response = $this->post(route('bo.invoicing.credit-notes.store'), [
            'invoice_id' => $invoice->id,
            'reason' => 'Trop',
            'items' => [
                ['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '101.00'],
            ],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertDatabaseCount('credit_notes', 0);
    }

    public function test_issues_a_credit_note_and_applies_it(): void
    {
        $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(10000);
        $this->post(route('bo.invoicing.credit-notes.store'), [
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [
                ['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '40.00'],
            ],
        ]);
        $creditNote = CreditNote::firstOrFail();

        $response = $this->post(route('bo.invoicing.credit-notes.issue', $creditNote));

        $response->assertRedirect(route('bo.invoicing.credit-notes.show', $creditNote));
        $creditNote->refresh();
        $this->assertSame('fully_used', $creditNote->status->value);
        $this->assertSame('CN-2027-0001', $creditNote->credit_note_number);
        $this->assertSame(4000, (int) $creditNote->applications()->sum('amount_cents'));
    }

    public function test_fully_credits_a_discounted_invoice(): void
    {
        $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(15000, discountCents: 3000);
        $items = $invoice->items->map(fn (InvoiceItem $item): array => [
            'invoice_item_id' => $item->id,
            'description' => $item->description,
            'quantity' => $item->quantity,
            'unit_price' => number_format($item->unit_price_cents / 100, 2, '.', ''),
        ])->all();

        $this->postJson(route('bo.invoicing.credit-notes.preview'), ['items' => $items])
            ->assertOk()
            ->assertJsonPath('total_cents', 12000);

        $this->post(route('bo.invoicing.credit-notes.store'), [
            'invoice_id' => $invoice->id,
            'reason' => 'Annulation complète',
            'issue_date' => '2027-01-20',
            'items' => $items,
        ])->assertSessionHasNoErrors();
        $creditNote = CreditNote::firstOrFail();

        $this->put(route('bo.invoicing.credit-notes.update', $creditNote), [
            'reason' => 'Annulation complète',
            'issue_date' => '2027-01-20',
            'items' => $items,
        ])->assertSessionHasNoErrors();

        $this->post(route('bo.invoicing.credit-notes.issue', $creditNote))->assertSessionHasNoErrors();

        $this->assertSame(12000, $creditNote->fresh()->total_cents);
        $this->assertSame(12000, (int) $invoice->creditNoteApplications()->sum('amount_cents'));
        $this->assertSame('paid', $invoice->fresh()->status->value);
    }

    public function test_rejects_a_credit_note_with_a_negative_total(): void
    {
        $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(10000);

        $this->post(route('bo.invoicing.credit-notes.store'), [
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'items' => [
                ['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '10.00'],
                ['description' => 'Remise', 'quantity' => '1', 'unit_price' => '-20.00'],
            ],
        ])->assertSessionHasErrors(['items' => "Le montant de l'avoir doit être positif."]);

        $this->assertDatabaseCount('credit_notes', 0);
    }

    public function test_updates_and_deletes_a_credit_note_draft(): void
    {
        $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(10000);
        $this->post(route('bo.invoicing.credit-notes.store'), [
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'items' => [
                ['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '40.00'],
            ],
        ]);
        $creditNote = CreditNote::firstOrFail();

        $this->put(route('bo.invoicing.credit-notes.update', $creditNote), [
            'reason' => 'Correction mise à jour',
            'items' => [
                ['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '30.00'],
            ],
        ])->assertRedirect(route('bo.invoicing.credit-notes.show', $creditNote));

        $this->assertSame(3000, $creditNote->fresh()->total_cents);

        $listUrl = route('bo.invoicing.credit-notes.index', ['page' => 2, 'status' => 'draft']);

        $this->from($listUrl)
            ->delete(route('bo.invoicing.credit-notes.destroy', $creditNote))
            ->assertRedirect($listUrl);

        $this->assertModelMissing($creditNote);
    }

    public function test_rejects_a_line_of_another_invoice(): void
    {
        $this->actingAsAdmin();
        $invoice = $this->issuedInvoice(10000);
        $foreignItem = $this->issuedInvoice(10000)->items->sole();
        $data = [
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'items' => [
                ['invoice_item_id' => $invoice->items->sole()->id, 'description' => 'Avoir', 'quantity' => '1', 'unit_price' => '40.00'],
            ],
        ];
        $this->post(route('bo.invoicing.credit-notes.store'), $data)->assertSessionHasNoErrors();
        $creditNote = CreditNote::sole();
        $data['items'][0]['invoice_item_id'] = $foreignItem->id;
        $error = ['items.0.invoice_item_id' => 'La ligne d’origine n’appartient pas à la facture créditée.'];

        $this->post(route('bo.invoicing.credit-notes.store'), $data)->assertSessionHasErrors($error);
        $this->put(route('bo.invoicing.credit-notes.update', $creditNote), $data)->assertSessionHasErrors($error);

        $this->assertDatabaseCount('credit_notes', 1);
        $this->assertSame($invoice->items->sole()->id, $creditNote->items()->sole()->invoice_item_id);
    }

    public function test_rejects_an_issue_date_outside_the_open_years(): void
    {
        $this->travelTo('2027-06-15');
        $this->actingAsAdmin();
        $data = [
            'invoice_id' => $this->issuedInvoice(10000)->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '40.00']],
        ];
        $this->post(route('bo.invoicing.credit-notes.store'), $data)->assertSessionHasNoErrors();
        $creditNote = CreditNote::sole();
        $data['issue_date'] = '2019-01-20';
        $error = ['issue_date' => 'La date d’émission doit être comprise entre le 01.01.2026 et le 31.12.2028.'];

        $this->post(route('bo.invoicing.credit-notes.store'), $data)->assertSessionHasErrors($error);
        $this->put(route('bo.invoicing.credit-notes.update', $creditNote), $data)->assertSessionHasErrors($error);

        $this->assertSame('2027-01-20', CreditNote::sole()->issue_date->toDateString());
    }

    public function test_refuses_to_issue_a_draft_dated_outside_the_open_years(): void
    {
        $this->travelTo('2027-06-15');
        $this->actingAsAdmin();
        $this->post(route('bo.invoicing.credit-notes.store'), [
            'invoice_id' => $this->issuedInvoice(10000)->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [['description' => 'Avoir', 'quantity' => '1', 'unit_price' => '40.00']],
        ]);
        $creditNote = CreditNote::sole();
        $this->travelTo('2029-01-01');

        $this->post(route('bo.invoicing.credit-notes.issue', $creditNote))->assertSessionHasErrors();

        $this->assertSame('draft', $creditNote->fresh()->status->value);
        $this->assertNull($creditNote->fresh()->credit_note_number);
    }

    public function test_view_only_user_cannot_create_credit_notes(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['access backoffice', 'view invoices']);
        $invoice = $this->issuedInvoice(10000);

        $this->actingAs($viewer)
            ->get(route('bo.invoicing.credit-notes.create', ['invoice_id' => $invoice->id]))
            ->assertForbidden();
    }

    private function actingAsAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        return $admin;
    }

    private function issuedInvoice(int $amountCents, int $discountCents = 0): Invoice
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray([
            'billing_customer_id' => $customer->id,
            'delivery_method' => 'email',
            'issue_date' => '2027-01-15',
            'due_date' => '2027-02-14',
            'items' => [
                ['type' => 'fee', 'description' => 'Prestation', 'quantity' => '1', 'unit_price' => number_format($amountCents / 100, 2, '.', '')],
                ...($discountCents > 0 ? [['type' => 'discount', 'description' => 'Remise', 'quantity' => '1', 'unit_price' => number_format(-$discountCents / 100, 2, '.', '')]] : []),
            ],
        ]), $actor);

        return app(IssueInvoice::class)->execute($invoice, $actor);
    }
}
