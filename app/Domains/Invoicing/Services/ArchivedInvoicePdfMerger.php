<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Exceptions\FinancialDocumentAltered;
use App\Domains\Invoicing\Exceptions\FinancialDocumentUnavailable;
use App\Domains\Invoicing\Exceptions\InvoiceDeliveryException;
use App\Domains\Invoicing\Models\Invoice;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

class ArchivedInvoicePdfMerger
{
    public function __construct(
        private readonly FinancialDocumentArchiver $archiver,
    ) {}

    /**
     * @param  iterable<int, Invoice>  $invoices
     */
    public function merge(iterable $invoices): string
    {
        $pdf = new Fpdi('P', 'mm', 'A4');
        $hasPages = false;

        foreach ($invoices as $invoice) {
            try {
                $source = $this->archiver->read($invoice->document);
            } catch (FinancialDocumentUnavailable) {
                throw InvoiceDeliveryException::documentUnavailable();
            } catch (FinancialDocumentAltered) {
                throw InvoiceDeliveryException::documentAltered($invoice);
            }

            $pageCount = $pdf->setSourceFile(StreamReader::createByString($source));

            for ($page = 1; $page <= $pageCount; $page++) {
                $template = $pdf->importPage($page);
                $pdf->AddPage();
                $pdf->useTemplate($template);
                $hasPages = true;
            }
        }

        if (! $hasPages) {
            throw InvoiceDeliveryException::noInvoices();
        }

        return $pdf->Output('S');
    }
}
