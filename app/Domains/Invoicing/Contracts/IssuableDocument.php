<?php

namespace App\Domains\Invoicing\Contracts;

use App\Domains\Invoicing\Enums\FinancialDocumentType;
use App\Domains\Invoicing\Services\FinancialDocumentGenerator;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * A numbered document that is archived as a PDF when it is issued.
 *
 * @phpstan-require-extends Model
 */
interface IssuableDocument
{
    public function documentType(): FinancialDocumentType;

    public function generatePdf(FinancialDocumentGenerator $generator): string;

    /**
     * The exception that refuses the issuance, whose message is shown to the user.
     */
    public function notIssuable(string $reason): RuntimeException;

    /**
     * Identifiers that help to find the document from a log entry.
     *
     * @return array<string, int|string|null>
     */
    public function logContext(): array;
}
