<?php

namespace App\Domains\Invoicing\Services;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Sprain\SwissQrBill\PaymentPart\Output\FpdfOutput\FpdfOutput;
use Sprain\SwissQrBill\QrBill;

class SwissQrBillPdfAppender
{
    private const float PAGE_NUMBER_Y = 283;

    /**
     * Nothing may be printed on the QR-bill, which covers the bottom of the last page from 192mm.
     */
    private const float PAGE_NUMBER_Y_ABOVE_QR_BILL = 187.5;

    /**
     * Prints the QR-bill at the bottom of the last page, which the view must keep free with a "qr-bill-space" block.
     */
    public function append(string $pdf, QrBill $qrBill): string
    {
        $document = new Fpdi('P', 'mm', 'A4');
        $pageCount = $document->setSourceFile(StreamReader::createByString($pdf));

        for ($page = 1; $page <= $pageCount; $page++) {
            $template = $document->importPage($page);
            $document->AddPage();
            $document->useTemplate($template);

            if ($pageCount > 1) {
                $this->printPageNumber($document, $page, $pageCount);
            }
        }

        (new FpdfOutput($qrBill, 'fr', $document))->getPaymentPart();

        return $document->Output('S');
    }

    private function printPageNumber(Fpdi $document, int $page, int $pageCount): void
    {
        $document->SetAutoPageBreak(false);
        $document->SetFont('Helvetica', '', 8);
        $document->SetTextColor(100, 116, 139);
        $document->SetXY(162, $page === $pageCount ? self::PAGE_NUMBER_Y_ABOVE_QR_BILL : self::PAGE_NUMBER_Y);
        $document->Cell(30, 4, "{$page}/{$pageCount}", align: 'R');
    }
}
