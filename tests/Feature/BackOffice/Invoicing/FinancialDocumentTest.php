<?php

namespace Tests\Feature\BackOffice\Invoicing;

use App\Domains\Invoicing\Actions\CreditNotes\CreateCreditNote;
use App\Domains\Invoicing\Actions\CreditNotes\CreateCreditNoteReversal;
use App\Domains\Invoicing\Actions\CreditNotes\IssueCreditNote;
use App\Domains\Invoicing\Actions\CreditNotes\IssueCreditNoteReversal;
use App\Domains\Invoicing\Actions\CreditNotes\ReverseCreditNoteApplication;
use App\Domains\Invoicing\Actions\Invoices\CreateInvoice;
use App\Domains\Invoicing\Actions\Invoices\IssueInvoice;
use App\Domains\Invoicing\Data\InvoiceData;
use App\Domains\Invoicing\Enums\CreditNoteStatus;
use App\Domains\Invoicing\Enums\FinancialDocumentStatus;
use App\Domains\Invoicing\Exceptions\CreditNoteNotIssuable;
use App\Domains\Invoicing\Exceptions\CreditNoteReversalNotIssuable;
use App\Domains\Invoicing\Exceptions\FinancialDocumentAlreadyArchived;
use App\Domains\Invoicing\Exceptions\InvoiceNotIssuable;
use App\Domains\Invoicing\Exceptions\InvoicingSettingsMissing;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Domains\Invoicing\Models\FinancialDocument;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoicingSettings;
use App\Domains\Invoicing\Services\FinancialDocumentArchiver;
use App\Domains\Invoicing\Services\FinancialDocumentGenerator;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class FinancialDocumentTest extends TestCase
{
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    public function test_marks_document_failed_when_storage_write_fails(): void
    {
        Exceptions::fake();
        Log::spy();
        $invoice = Invoice::factory()->create();
        $document = FinancialDocument::create([
            'documentable_type' => $invoice->getMorphClass(),
            'documentable_id' => $invoice->id,
            'status' => FinancialDocumentStatus::Pending,
            'disk' => 'missing-disk',
            'path' => 'invoices/2027/2027-0001.pdf',
            'sha256' => hash('sha256', 'pdf'),
            'generated_at' => now(),
        ]);

        app(FinancialDocumentArchiver::class)->store($document->id, '%PDF-1.4 fake');

        Exceptions::assertReportedCount(1);
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context): bool => $message === 'Financial document archiving failed'
                && $context['financial_document_id'] === $document->id
                && $context['documentable_id'] === $invoice->id,
        );

        $document->refresh();

        $this->assertSame(FinancialDocumentStatus::Failed, $document->status);
        $this->assertNotNull($document->error);
    }

    public function test_retry_regenerates_and_stores_a_failed_document(): void
    {
        $invoice = Invoice::factory()->create();
        $document = FinancialDocument::create([
            'documentable_type' => $invoice->getMorphClass(),
            'documentable_id' => $invoice->id,
            'status' => FinancialDocumentStatus::Failed,
            'disk' => 'local',
            'path' => 'invoices/2027/2027-0001.pdf',
            'sha256' => hash('sha256', 'old'),
            'error' => 'Disk unavailable',
            'generated_at' => now(),
        ]);

        $document = app(FinancialDocumentArchiver::class)
            ->retry($document, app(FinancialDocumentGenerator::class));

        $this->assertSame(FinancialDocumentStatus::Stored, $document->status);
        $this->assertNull($document->error);
        $this->assertNotNull($document->archived_at);
    }

    public function test_manager_can_retry_a_failed_document(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $invoice = Invoice::factory()->create();
        $document = FinancialDocument::create([
            'documentable_type' => $invoice->getMorphClass(),
            'documentable_id' => $invoice->id,
            'status' => FinancialDocumentStatus::Failed,
            'disk' => 'local',
            'path' => 'invoices/2027/2027-0001.pdf',
            'sha256' => hash('sha256', 'old'),
            'error' => 'Disk unavailable',
            'generated_at' => now(),
        ]);
        $user = User::factory()->create();
        $user->givePermissionTo(['access backoffice', 'manage invoicing']);

        $this->actingAs($user)
            ->post(route('bo.invoicing.financial-documents.retry', $document))
            ->assertSessionHas('success');

        $this->assertSame(FinancialDocumentStatus::Stored, $document->fresh()->status);
    }

    public function test_an_interrupted_document_can_be_retried_once_it_is_clearly_stuck(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $document = $this->pendingDocument();
        $user = User::factory()->create();
        $user->givePermissionTo(['access backoffice', 'manage invoicing']);

        $this->actingAs($user)
            ->post(route('bo.invoicing.financial-documents.retry', $document))
            ->assertSessionHasErrors(['document' => 'Ce PDF est déjà archivé ou en cours d’archivage.']);
        $this->assertSame(FinancialDocumentStatus::Pending, $document->fresh()->status);

        $this->travel(FinancialDocument::PENDING_GRACE_MINUTES)->minutes();

        $this->post(route('bo.invoicing.financial-documents.retry', $document))->assertSessionHas('success');
        $this->assertSame(FinancialDocumentStatus::Stored, $document->fresh()->status);
    }

    public function test_scheduled_retry_archives_interrupted_documents_only(): void
    {
        $interrupted = $this->pendingDocument();
        $this->travel(FinancialDocument::PENDING_GRACE_MINUTES)->minutes();
        $inProgress = $this->pendingDocument();

        $scheduled = collect(app(Schedule::class)->events())
            ->contains(fn (Event $event): bool => str_contains((string) $event->command, 'invoicing:retry-documents'));
        $this->artisan('invoicing:retry-documents')->assertSuccessful();

        $this->assertTrue($scheduled);
        $this->assertSame(FinancialDocumentStatus::Stored, $interrupted->fresh()->status);
        $this->assertSame(FinancialDocumentStatus::Pending, $inProgress->fresh()->status);
    }

    public function test_failed_retry_does_not_show_the_technical_error(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        Exceptions::fake();
        $invoice = Invoice::factory()->create();
        $document = FinancialDocument::create([
            'documentable_type' => $invoice->getMorphClass(),
            'documentable_id' => $invoice->id,
            'status' => FinancialDocumentStatus::Failed,
            'disk' => 'missing-disk',
            'path' => 'invoices/2027/2027-0001.pdf',
            'sha256' => hash('sha256', 'old'),
            'generated_at' => now(),
        ]);
        $user = User::factory()->create();
        $user->givePermissionTo(['access backoffice', 'manage invoicing']);

        $this->actingAs($user)
            ->post(route('bo.invoicing.financial-documents.retry', $document))
            ->assertSessionHasErrors(['document' => 'Le PDF n’a pas pu être archivé.']);

        Exceptions::assertReportedCount(1);
    }

    public function test_an_archived_document_cannot_be_retried(): void
    {
        $document = $this->issuedInvoice()->document;
        Storage::disk($document->disk)->put($document->path, 'as issued');

        try {
            app(FinancialDocumentArchiver::class)->retry($document, app(FinancialDocumentGenerator::class));
            $this->fail('The archived document should not have been retried.');
        } catch (FinancialDocumentAlreadyArchived) {
            $this->assertSame('as issued', Storage::disk($document->disk)->get($document->path));
        }
    }

    public function test_pdf_generation_failure_rolls_back_issuance(): void
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);

        Exceptions::fake();
        Log::spy();
        $this->app->instance(FinancialDocumentGenerator::class, $this->failingGenerator());

        try {
            app(IssueInvoice::class)->execute($invoice, $actor);
            $this->fail('Issuance should have failed.');
        } catch (InvoiceNotIssuable $exception) {
            $this->assertSame(
                "La facture #{$invoice->id} ne peut pas être émise : le document PDF n’a pas pu être généré.",
                $exception->getMessage(),
            );
        }

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Generator failed');
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context): bool => $message === 'Invoice PDF generation failed'
                && $context['invoice_id'] === $invoice->id,
        );

        $this->assertSame('draft', $invoice->fresh()->status->value);
        $this->assertDatabaseCount('financial_documents', 0);
    }

    public function test_issuance_marks_document_failed_when_after_commit_storage_fails(): void
    {
        config(['invoicing.documents.disk' => 'missing-disk']);
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);

        $issued = app(IssueInvoice::class)->execute($invoice, $actor);

        $this->assertSame('issued', $issued->status->value);
        $this->assertSame(FinancialDocumentStatus::Failed, $issued->document?->status);
        $this->assertNotNull($issued->document?->error);
    }

    public function test_issuance_is_blocked_when_settings_are_missing(): void
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);
        InvoicingSettings::query()->delete();

        $this->expectException(InvoicingSettingsMissing::class);

        app(IssueInvoice::class)->execute($invoice, $actor);
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceData(int $customerId): array
    {
        return [
            'billing_customer_id' => $customerId,
            'delivery_method' => 'email',
            'issue_date' => '2027-01-15',
            'due_date' => '2027-02-14',
            'items' => [
                ['type' => 'fee', 'description' => 'Cotisation', 'quantity' => '1', 'unit_price' => '150.00'],
            ],
        ];
    }

    public function test_credit_note_pdf_generation_failure_rolls_back_issuance(): void
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);
        app(IssueInvoice::class)->execute($invoice, $actor);
        $creditNote = app(CreateCreditNote::class)->execute([
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [
                ['description' => 'Correction', 'quantity' => '1', 'unit_price' => '50.00'],
            ],
        ], $actor);

        Exceptions::fake();
        Log::spy();
        $this->app->instance(FinancialDocumentGenerator::class, $this->failingGenerator());

        try {
            app(IssueCreditNote::class)->execute($creditNote, $actor);
            $this->fail('Credit note issuance should have failed.');
        } catch (CreditNoteNotIssuable $exception) {
            $this->assertStringContainsString('PDF', $exception->getMessage());
        }

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Generator failed');
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context): bool => $message === 'Credit note PDF generation failed'
                && $context['credit_note_id'] === $creditNote->id
                && $context['invoice_id'] === $invoice->id,
        );

        $creditNote->refresh();
        $this->assertSame(CreditNoteStatus::Draft, $creditNote->status);
        $this->assertNull($creditNote->credit_note_number);
        $this->assertNull($creditNote->document);
        $this->assertDatabaseMissing('financial_documents', [
            'documentable_type' => $creditNote->getMorphClass(),
            'documentable_id' => $creditNote->id,
        ]);
    }

    public function test_credit_note_reversal_pdf_generation_failure_rolls_back_issuance(): void
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);
        app(IssueInvoice::class)->execute($invoice, $actor);
        $creditNote = app(CreateCreditNote::class)->execute([
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [
                ['description' => 'Correction', 'quantity' => '1', 'unit_price' => '50.00'],
            ],
        ], $actor);
        $creditNote = app(IssueCreditNote::class)->execute($creditNote, $actor);
        app(ReverseCreditNoteApplication::class)->execute(
            $creditNote->applications()->firstOrFail(),
            5000,
            'Recredit',
            $actor,
        );
        $reversal = app(CreateCreditNoteReversal::class)->execute($creditNote->fresh(), [
            'reason' => 'Annulation',
            'issue_date' => '2027-02-01',
            'items' => [
                ['description' => 'Annulation', 'amount' => '50.00'],
            ],
        ], $actor);

        Exceptions::fake();
        Log::spy();
        $this->app->instance(FinancialDocumentGenerator::class, $this->failingGenerator());

        try {
            app(IssueCreditNoteReversal::class)->execute($reversal, $actor);
            $this->fail('Credit note reversal issuance should have failed.');
        } catch (CreditNoteReversalNotIssuable $exception) {
            $this->assertStringContainsString('PDF', $exception->getMessage());
        }

        Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Generator failed');
        Log::shouldHaveReceived('error')->withArgs(
            fn (string $message, array $context): bool => $message === 'Credit note reversal PDF generation failed'
                && $context['credit_note_reversal_id'] === $reversal->id
                && $context['credit_note_id'] === $creditNote->id,
        );

        $reversal->refresh();
        $this->assertSame('draft', $reversal->status->value);
        $this->assertNull($reversal->credit_note_reversal_number);
        $this->assertNull($reversal->document);
        $this->assertDatabaseMissing('financial_documents', [
            'documentable_type' => $reversal->getMorphClass(),
            'documentable_id' => $reversal->id,
        ]);
    }

    public function test_credit_notes_and_reversals_are_archived_under_their_own_directory_and_year(): void
    {
        $actor = User::factory()->create();
        $creditNote = app(CreateCreditNote::class)->execute([
            'invoice_id' => $this->issuedInvoice()->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [
                ['description' => 'Correction', 'quantity' => '1', 'unit_price' => '50.00'],
            ],
        ], $actor);

        $issuedCreditNote = app(IssueCreditNote::class)->execute($creditNote, $actor);
        app(ReverseCreditNoteApplication::class)->execute(
            $issuedCreditNote->applications()->firstOrFail(),
            5000,
            'Annulation',
            $actor,
        );
        $reversal = app(CreateCreditNoteReversal::class)->execute($issuedCreditNote->fresh(), [
            'reason' => 'Annulation',
            'issue_date' => '2028-01-10',
            'items' => [
                ['description' => 'Annulation', 'amount' => '50.00'],
            ],
        ], $actor);
        $issuedReversal = app(IssueCreditNoteReversal::class)->execute($reversal, $actor);

        $this->assertSame('credit-notes/2027/CN-2027-0001.pdf', $issuedCreditNote->document->path);
        $this->assertSame('credit-note-reversals/2028/CNR-2028-0001.pdf', $issuedReversal->document->path);
    }

    private function issuedInvoice(): Invoice
    {
        $actor = User::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData(BillingCustomer::factory()->create()->id)), $actor);

        return app(IssueInvoice::class)->execute($invoice, $actor);
    }

    private function failingGenerator(): FinancialDocumentGenerator
    {
        return new class implements FinancialDocumentGenerator
        {
            public function invoice(Invoice $invoice): string
            {
                throw new RuntimeException('Generator failed');
            }

            public function creditNote(CreditNote $creditNote): string
            {
                throw new RuntimeException('Generator failed');
            }

            public function creditNoteReversal(CreditNoteReversal $reversal): string
            {
                throw new RuntimeException('Generator failed');
            }
        };
    }

    private function pendingDocument(): FinancialDocument
    {
        $invoice = Invoice::factory()->create();

        return FinancialDocument::create([
            'documentable_type' => $invoice->getMorphClass(),
            'documentable_id' => $invoice->id,
            'status' => FinancialDocumentStatus::Pending,
            'disk' => 'local',
            'path' => "invoices/2027/{$invoice->id}.pdf",
            'sha256' => hash('sha256', 'old'),
            'generated_at' => now(),
        ]);
    }
}
