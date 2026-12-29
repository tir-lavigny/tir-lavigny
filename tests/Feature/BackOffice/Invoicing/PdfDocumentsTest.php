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
use App\Domains\Invoicing\Enums\FinancialDocumentStatus;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Models\InvoiceItem;
use App\Domains\Invoicing\Models\InvoicingSettings;
use App\Domains\Invoicing\Services\FinancialDocumentArchiver;
use App\Domains\Invoicing\Services\FinancialDocumentGenerator;
use App\Domains\Invoicing\Services\PaymentReferenceGenerator;
use App\Domains\Invoicing\Services\PdfFinancialDocumentGenerator;
use App\Domains\Invoicing\Services\SwissQrBillFactory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Tests\Support\TravelsToInvoicingYear;
use Tests\TestCase;

class PdfDocumentsTest extends TestCase
{
    use RefreshDatabase;
    use TravelsToInvoicingYear;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(FinancialDocumentGenerator::class, PdfFinancialDocumentGenerator::class);
    }

    public function test_issues_an_invoice_with_a_valid_qr_bill_and_archived_document(): void
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);

        $issued = app(IssueInvoice::class)->execute($invoice, $actor);

        $this->assertNotNull($issued->document);
        $this->assertSame(FinancialDocumentStatus::Stored, $issued->document->status);
        $this->assertNotNull($issued->payment_reference);
        $this->assertSame('CH9300762011623852957', $issued->creditor_iban);
        $this->assertSame('invoices/2027/'.$issued->invoice_number.'.pdf', $issued->document->path);
    }

    public function test_embeds_the_font_when_the_storage_volume_has_no_font_directory(): void
    {
        $invoice = $this->issuedInvoice();
        $volume = sys_get_temp_dir().'/'.uniqid('storage-volume-');
        File::makeDirectory("{$volume}/framework/views", recursive: true);
        $this->app->useStoragePath($volume);
        config([
            'laravel-pdf.dompdf.font_dir' => storage_path('fonts'),
            'laravel-pdf.dompdf.font_cache' => storage_path('fonts'),
        ]);

        try {
            $pdf = app(FinancialDocumentGenerator::class)->invoice($invoice);
        } finally {
            File::deleteDirectory($volume);
        }

        $this->assertStringContainsString('InstrumentSans', $pdf);
        $this->assertStringNotContainsString('Times', $pdf);
    }

    public function test_generates_and_archives_an_invoice_pdf_with_the_qr_bill_on_the_same_page(): void
    {
        $invoice = $this->issuedInvoice();
        $generator = app(FinancialDocumentGenerator::class);
        $archiver = app(FinancialDocumentArchiver::class);

        $pdf = $generator->invoice($invoice);
        $document = $archiver->queue($invoice, $pdf, $invoice->invoice_number);
        $archiver->store($document->id, $pdf);
        $document->refresh();

        $this->assertSame(FinancialDocumentStatus::Stored, $document->status);
        $this->assertTrue(Storage::disk($document->disk)->exists($document->path));
        $this->assertSame(hash('sha256', $pdf), $document->sha256);
        $this->assertStringStartsWith('%PDF', $pdf);

        $pdfReader = new Fpdi;
        $pageCount = $pdfReader->setSourceFile(Storage::disk($document->disk)->path($document->path));

        $this->assertSame(1, $pageCount);
    }

    #[TestWith([8, 1], 'the lines leave room for the QR-bill')]
    #[TestWith([9, 2], 'the totals move to the next page with the QR-bill')]
    #[TestWith([40, 2], 'the lines continue on the page of the QR-bill')]
    public function test_the_qr_bill_never_covers_the_invoice_nor_takes_a_page_of_its_own(int $lines, int $expectedPages): void
    {
        $invoice = $this->issuedInvoice();
        $invoice->setRelation('items', InvoiceItem::factory()->count($lines)->make([
            'invoice_id' => $invoice->id,
            'description' => 'Repas',
        ]));

        $pdf = app(FinancialDocumentGenerator::class)->invoice($invoice);

        $this->assertSame($expectedPages, (new Fpdi)->setSourceFile(StreamReader::createByString($pdf)));
    }

    /**
     * @param  list<string>  $expectedNumbers
     */
    #[TestWith([1, []], 'a single page')]
    #[TestWith([40, ['1/2', '2/2']], 'two pages')]
    #[TestWith([60, ['1/3', '2/3', '3/3']], 'three pages')]
    public function test_numbers_the_pages_of_an_invoice_that_has_several(int $lines, array $expectedNumbers): void
    {
        $invoice = $this->issuedInvoice();
        $invoice->setRelation('items', InvoiceItem::factory()->count($lines)->make([
            'invoice_id' => $invoice->id,
            'description' => 'Repas',
        ]));

        $pdf = app(FinancialDocumentGenerator::class)->invoice($invoice);

        $this->assertSame($expectedNumbers, $this->pageNumbers($pdf));
    }

    public function test_the_invoice_asks_for_the_payment_before_the_due_date(): void
    {
        $invoice = $this->issuedInvoice();

        $html = view('pdfs.invoice', ['invoice' => $invoice, 'envelopeWindow' => 'left'])->render();

        $this->assertMatchesRegularExpression(
            '#<div class="payment-request">\s*Prière de payer le montant total jusqu’au 14\.02\.2027 en utilisant la référence de paiement ci-dessous\.\s*</div>#u',
            $html,
        );
    }

    public function test_prints_the_subject_next_to_the_number_when_there_is_one(): void
    {
        $invoice = $this->issuedInvoice();
        $page = fn (): string => strip_tags(view('pdfs.invoice', ['invoice' => $invoice, 'envelopeWindow' => 'left'])->render());

        $this->assertMatchesRegularExpression('/Facture2027-0001\s*Émise/u', $page());

        $invoice->subject = 'Voyage à Berne & Thoune';

        $this->assertStringContainsString('Facture2027-0001 · Voyage à Berne &amp; Thoune', $page());
    }

    public function test_the_discounts_explain_the_difference_between_the_subtotal_and_the_total(): void
    {
        $invoice = $this->issuedInvoice();
        $invoice->total_cents = 11000;

        $html = view('pdfs.invoice', ['invoice' => $invoice, 'envelopeWindow' => 'left'])->render();

        $this->assertMatchesRegularExpression(
            '#Sous-total</td>\s*<td class="right">150\.00</td>.*Rabais</td>\s*<td class="right">-40\.00</td>.*Total</td>\s*<td class="right">110\.00 CHF</td>#s',
            $html,
        );
    }

    public function test_an_invoice_without_discount_has_no_discount_total(): void
    {
        $invoice = $this->issuedInvoice();

        $html = view('pdfs.invoice', ['invoice' => $invoice, 'envelopeWindow' => 'left'])->render();

        $this->assertStringNotContainsString('Rabais', $html);
    }

    public function test_documents_of_a_creditor_without_street_go_from_the_name_to_the_city(): void
    {
        InvoicingSettings::query()->update(['creditor_address' => null]);
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $draft = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);

        $invoice = app(IssueInvoice::class)->execute($draft, $actor);

        $this->assertNull($invoice->creditor_address);
        $this->assertSame(FinancialDocumentStatus::Stored, $invoice->document->status);
        $this->assertSame(
            ['S', 'Société de Tir à Lavigny', null, null, '1175', 'Lavigny', 'CH'],
            app(SwissQrBillFactory::class)->forInvoice($invoice)->getCreditor()->getQrCodeData(),
        );

        $creditNote = CreditNote::factory()->create([
            'creditor_name' => 'Société de Tir à Lavigny',
            'creditor_postal_code' => '1175',
            'creditor_city' => 'Lavigny',
        ]);
        $documents = [
            view('pdfs.invoice', ['invoice' => $invoice, 'envelopeWindow' => 'left']),
            view('pdfs.invoice', ['invoice' => $invoice, 'envelopeWindow' => 'right']),
            view('pdfs.credit-note', ['creditNote' => $creditNote, 'envelopeWindow' => 'left']),
            view('pdfs.credit-note', ['creditNote' => $creditNote, 'envelopeWindow' => 'right']),
            view('emails.invoice-issued-text', ['invoice' => $invoice]),
        ];

        foreach ($documents as $document) {
            $this->assertMatchesRegularExpression(
                '#Société de Tir à Lavigny(</div>\s*<div class="brand-meta">)?\s*1175 Lavigny#u',
                $document->render(),
            );
        }
    }

    public function test_an_invoice_without_anything_to_pay_has_no_qr_bill(): void
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $data = $this->invoiceData($customer->id);
        $data['items'][] = ['type' => 'discount', 'description' => 'Exonération', 'quantity' => '1', 'unit_price' => '-150.00'];
        $draft = app(CreateInvoice::class)->execute(InvoiceData::fromArray($data), $actor);
        $invoice = app(IssueInvoice::class)->execute($draft, $actor);
        $archivedPdf = Storage::disk($invoice->document->disk)->path($invoice->document->path);

        $this->assertSame(0, $invoice->total_cents);
        $this->assertSame(1, (new Fpdi)->setSourceFile($archivedPdf));

        $documents = [
            view('pdfs.invoice', ['invoice' => $invoice, 'envelopeWindow' => 'left'])->render(),
            view('emails.invoice-issued-text', ['invoice' => $invoice])->render(),
        ];

        foreach ($documents as $document) {
            $this->assertStringContainsString('Aucun paiement n’est requis', $document);
            $this->assertStringNotContainsString('QR-bill', $document);
            $this->assertStringNotContainsString((string) $invoice->payment_reference, $document);
        }
    }

    public function test_qr_bill_uses_scor_reference_and_human_readable_information(): void
    {
        $invoice = $this->issuedInvoice();
        $qrBill = app(SwissQrBillFactory::class)->forInvoice($invoice);

        $this->assertCount(0, $qrBill->getViolations());
        $this->assertSame('SCOR', $qrBill->getPaymentReference()?->getType());
        $this->assertStringStartsWith('RF', (string) $qrBill->getPaymentReference()?->getReference());
        $this->assertSame("Facture {$invoice->invoice_number}", $qrBill->getAdditionalInformation()?->getFormattedString());
        $this->assertSame(150.0, $qrBill->getPaymentAmountInformation()->getAmount());
        $this->assertSame($invoice->recipient_name, $qrBill->getUltimateDebtor()?->getName());
    }

    #[TestWith(['Đorđe Petrović', 'Dorde Petrovic'], 'Slavic letters')]
    #[TestWith(['Işıl Yılmaz', 'Isil Yilmaz'], 'Turkish letters')]
    #[TestWith(['Łukasz Müller', 'Lukasz Müller'], 'only the unsupported letters are replaced')]
    #[TestWith(['Zoé Škoda', 'Zoé Škoda'], 'supported accents are kept')]
    #[TestWith(["Zoe\u{0301} Muller", 'Zoé Muller'], 'an accent stored as a separate character')]
    public function test_the_qr_bill_prints_the_same_readable_name_as_its_qr_code(string $name, string $expectedName): void
    {
        $invoice = $this->issuedInvoice();
        $invoice->recipient_name = $name;
        $invoice->creditor_name = $name;

        $qrBill = app(SwissQrBillFactory::class)->forInvoice($invoice);
        $printed = $this->pageContent(app(FinancialDocumentGenerator::class)->invoice($invoice));

        $this->assertSame(2, substr_count($qrBill->getQrCode()->getText(), "\n{$expectedName}\n"));
        $this->assertSame(4, substr_count($printed, '('.mb_convert_encoding($expectedName, 'CP1252', 'UTF-8').') Tj'));
    }

    public function test_pdf_view_omits_swiss_country_from_recipient_address(): void
    {
        $invoice = $this->issuedInvoice();
        $html = view('pdfs.invoice', [
            'invoice' => $invoice,
            'envelopeWindow' => 'left',
        ])->render();

        preg_match('/<div class="address-window.*?<\/div>/s', $html, $swissAddress);
        $this->assertStringNotContainsString('CH', strip_tags($swissAddress[0]));

        $invoice->recipient_country = 'FR';
        $html = view('pdfs.invoice', [
            'invoice' => $invoice,
            'envelopeWindow' => 'left',
        ])->render();

        preg_match('/<div class="address-window.*?<\/div>/s', $html, $foreignAddress);
        $this->assertStringContainsString('FR', strip_tags($foreignAddress[0]));
    }

    public function test_right_window_mirrors_recipient_and_creditor_blocks(): void
    {
        $invoice = $this->issuedInvoice();
        $html = view('pdfs.invoice', [
            'invoice' => $invoice,
            'envelopeWindow' => 'right',
        ])->render();

        $this->assertStringContainsString('address-window window-right', $html);
        $this->assertStringContainsString('brand-left', $html);
    }

    public function test_generates_pdf_for_right_window_setting(): void
    {
        InvoicingSettings::query()->update(['envelope_window' => 'right']);
        $invoice = $this->issuedInvoice();
        $pdf = app(FinancialDocumentGenerator::class)->invoice($invoice);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('brand-left', view('pdfs.invoice', [
            'invoice' => $invoice,
            'envelopeWindow' => 'right',
        ])->render());
    }

    public function test_generates_credit_note_and_reversal_pdf_documents(): void
    {
        $actor = User::factory()->create();
        $customer = BillingCustomer::factory()->create();
        $invoice = app(CreateInvoice::class)->execute(InvoiceData::fromArray($this->invoiceData($customer->id)), $actor);
        $invoice = app(IssueInvoice::class)->execute($invoice, $actor);

        $creditNote = app(CreateCreditNote::class)->execute([
            'invoice_id' => $invoice->id,
            'reason' => 'Correction',
            'issue_date' => '2027-01-20',
            'items' => [
                ['description' => 'Correction', 'quantity' => '1', 'unit_price' => '50.00'],
            ],
        ], $actor);
        $creditNote = app(IssueCreditNote::class)->execute($creditNote, $actor);

        $this->assertSame(FinancialDocumentStatus::Stored, $creditNote->document?->status);
        $this->assertStringStartsWith(
            '%PDF',
            Storage::disk($creditNote->document->disk)->get($creditNote->document->path),
        );

        $application = $creditNote->applications()->firstOrFail();
        app(ReverseCreditNoteApplication::class)->execute($application, 5000, 'Correction', $actor);
        $creditNote = CreditNote::query()->findOrFail($creditNote->id);

        $reversal = app(CreateCreditNoteReversal::class)->execute($creditNote, [
            'reason' => 'Annulation',
            'issue_date' => '2027-02-01',
            'items' => [
                ['description' => 'Annulation', 'amount' => '50.00'],
            ],
        ], $actor);
        $reversal = app(IssueCreditNoteReversal::class)->execute($reversal, $actor);

        $this->assertSame(FinancialDocumentStatus::Stored, $reversal->document?->status);
        $this->assertStringStartsWith(
            '%PDF',
            Storage::disk($reversal->document->disk)->get($reversal->document->path),
        );
    }

    /**
     * @return list<string>
     */
    private function pageNumbers(string $pdf): array
    {
        preg_match_all('#\((\d+/\d+)\) Tj#', $this->pageContent($pdf), $numbers);

        return $numbers[1];
    }

    /**
     * FPDF ends lines with "\n" only: a "\r" before "endstream" is the last byte of the compressed data.
     */
    private function pageContent(string $pdf): string
    {
        preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $streams);

        return implode("\n", array_map(fn (string $stream): string => (string) @gzuncompress($stream), $streams[1]));
    }

    private function issuedInvoice(): Invoice
    {
        $invoice = Invoice::factory()->create([
            'status' => 'draft',
            'invoice_number' => null,
            'issue_date' => '2027-01-15',
            'due_date' => '2027-02-14',
            'subtotal_cents' => 15000,
            'total_cents' => 15000,
        ]);

        InvoiceItem::factory()->create([
            'invoice_id' => $invoice->id,
            'description' => 'Cotisation',
            'quantity' => 1,
            'unit_price_cents' => 15000,
            'total_cents' => 15000,
            'position' => 1,
        ]);

        $invoice->update([
            'status' => 'issued',
            'invoice_number' => '2027-0001',
            'issued_at' => now(),
            'payment_reference' => app(PaymentReferenceGenerator::class)
                ->forInvoiceNumber('2027-0001'),
            'creditor_name' => 'Société de Tir à Lavigny',
            'creditor_address' => 'Rue du Stand 1',
            'creditor_postal_code' => '1175',
            'creditor_city' => 'Lavigny',
            'creditor_country' => 'CH',
            'creditor_iban' => 'CH9300762011623852957',
        ]);

        return $invoice->load('items');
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
}
