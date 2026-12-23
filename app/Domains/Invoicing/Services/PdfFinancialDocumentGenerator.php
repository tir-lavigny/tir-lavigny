<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Models\CreditNoteReversal;
use App\Domains\Invoicing\Models\Invoice;

class PdfFinancialDocumentGenerator implements FinancialDocumentGenerator
{
    public function __construct(
        private readonly PdfRenderer $renderer,
        private readonly SwissQrBillFactory $qrBills,
        private readonly SwissQrBillPdfAppender $qrBillAppender,
        private readonly InvoicingSettingsService $settings,
    ) {}

    public function invoice(Invoice $invoice): string
    {
        $content = $this->renderer->render('pdfs.invoice', [
            'invoice' => $invoice,
            'envelopeWindow' => $this->settings->envelopeWindow()->value,
        ]);

        if (! $invoice->requiresPayment()) {
            return $content;
        }

        return $this->qrBillAppender->append($content, $this->qrBills->forInvoice($invoice));
    }

    public function creditNote(CreditNote $creditNote): string
    {
        return $this->renderer->render('pdfs.credit-note', [
            'creditNote' => $creditNote,
            'envelopeWindow' => $this->settings->envelopeWindow()->value,
        ]);
    }

    public function creditNoteReversal(CreditNoteReversal $reversal): string
    {
        return $this->renderer->render('pdfs.credit-note-reversal', [
            'reversal' => $reversal,
            'envelopeWindow' => $this->settings->envelopeWindow()->value,
        ]);
    }
}
