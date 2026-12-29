<?php

namespace App\Http\Controllers\BackOffice\Invoicing\Concerns;

use App\Domains\Invoicing\Exceptions\FinancialDocumentAltered;
use App\Domains\Invoicing\Exceptions\FinancialDocumentUnavailable;
use App\Domains\Invoicing\Models\FinancialDocument;
use App\Domains\Invoicing\Services\FinancialDocumentArchiver;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait DownloadsFinancialDocuments
{
    /**
     * Downloads are plain links: only a flash message is shown after the full page load of the redirect.
     */
    private function downloadFinancialDocument(?FinancialDocument $document, string $filename): StreamedResponse|RedirectResponse
    {
        try {
            $pdf = app(FinancialDocumentArchiver::class)->read($document);
        } catch (FinancialDocumentUnavailable) {
            abort(404);
        } catch (FinancialDocumentAltered $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return response()->streamDownload(
            function () use ($pdf): void {
                echo $pdf;
            },
            $filename,
            ['Content-Type' => 'application/pdf'],
        );
    }
}
