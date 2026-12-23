<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Contracts\IssuableDocument;
use App\Domains\Invoicing\Support\IssueDateWindow;
use App\Models\User;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * The steps shared by every document that gets a number and an archived PDF. The rules that decide
 * whether a document may be issued stay in its own action.
 */
class DocumentIssuer
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly FinancialDocumentGenerator $generator,
        private readonly FinancialDocumentArchiver $archiver,
    ) {}

    public function issueDate(IssuableDocument $document): Carbon
    {
        $issueDate = $document->getAttribute('issue_date') ?? now()->startOfDay();

        if (! IssueDateWindow::contains($issueDate)) {
            throw $document->notIssuable(IssueDateWindow::requirement());
        }

        return $issueDate;
    }

    /**
     * Must run in the transaction that locked the document, so that a failure gives the number back.
     *
     * @param  Closure(string): array<string, mixed>  $attributes  receives the allocated number and returns the columns to save with it
     */
    public function issue(IssuableDocument $document, User $actor, Closure $attributes): string
    {
        $issueDate = $this->issueDate($document);
        $number = $this->numbers->allocate($document->documentType(), $issueDate->year);

        $document->update([
            'issue_date' => $issueDate,
            'issued_at' => now(),
            ...$attributes($number),
        ]);

        $this->archiver->queue($document, $this->generatePdf($document, $actor), $number);

        return $number;
    }

    private function generatePdf(IssuableDocument $document, User $actor): string
    {
        try {
            return $document->generatePdf($this->generator);
        } catch (Throwable $exception) {
            report($exception);

            Log::error("{$this->logName($document)} PDF generation failed", [
                ...$document->logContext(),
                'user_id' => $actor->id,
                'exception' => $exception,
            ]);

            throw $document->notIssuable('le document PDF n’a pas pu être généré.');
        }
    }

    private function logName(IssuableDocument $document): string
    {
        return Str::ucfirst(str_replace('_', ' ', $document->documentType()->value));
    }
}
