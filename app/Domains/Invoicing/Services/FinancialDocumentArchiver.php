<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Contracts\IssuableDocument;
use App\Domains\Invoicing\Enums\FinancialDocumentStatus;
use App\Domains\Invoicing\Exceptions\FinancialDocumentAlreadyArchived;
use App\Domains\Invoicing\Exceptions\FinancialDocumentAltered;
use App\Domains\Invoicing\Exceptions\FinancialDocumentUnavailable;
use App\Domains\Invoicing\Models\FinancialDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class FinancialDocumentArchiver
{
    public function queue(IssuableDocument $documentable, string $pdf, string $number): FinancialDocument
    {
        $year = $documentable->getAttribute('issue_date')->format('Y');
        $path = "{$documentable->documentType()->archiveDirectory()}/{$year}/{$number}.pdf";

        $document = FinancialDocument::create([
            'documentable_type' => $documentable->getMorphClass(),
            'documentable_id' => $documentable->getKey(),
            'status' => FinancialDocumentStatus::Pending,
            'disk' => config('invoicing.documents.disk', 'local'),
            'path' => $path,
            'sha256' => hash('sha256', $pdf),
            'error' => null,
            'generated_at' => now(),
            'archived_at' => null,
        ]);

        DB::afterCommit(fn () => $this->store($document->id, $pdf));

        return $document;
    }

    public function store(int $documentId, string $pdf): void
    {
        $document = FinancialDocument::query()->find($documentId);

        if ($document === null) {
            return;
        }

        try {
            if (! Storage::disk($document->disk)->put($document->path, $pdf)) {
                throw new RuntimeException('Le fichier PDF n’a pas pu être écrit.');
            }

            $document->update([
                'status' => FinancialDocumentStatus::Stored,
                'error' => null,
                'archived_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            $document->update([
                'status' => FinancialDocumentStatus::Failed,
                'error' => Str::limit($exception->getMessage(), 1000),
            ]);

            Log::error('Financial document archiving failed', [
                'financial_document_id' => $document->id,
                'documentable_type' => $document->documentable_type,
                'documentable_id' => $document->documentable_id,
                'disk' => $document->disk,
                'path' => $document->path,
                'exception' => $exception,
            ]);
        }
    }

    /**
     * Returns the archived PDF after checking that it still is the one that was issued.
     */
    public function read(?FinancialDocument $document): string
    {
        if (! $document?->isStored() || ! Storage::disk($document->disk)->exists($document->path)) {
            throw FinancialDocumentUnavailable::make();
        }

        $pdf = Storage::disk($document->disk)->get($document->path);

        if (! is_string($pdf)) {
            throw new RuntimeException('Le PDF archivé n’a pas pu être lu.');
        }

        if (! hash_equals($document->sha256, hash('sha256', $pdf))) {
            Log::error('Archived financial document does not match its hash', [
                'financial_document_id' => $document->id,
                'documentable_type' => $document->documentable_type,
                'documentable_id' => $document->documentable_id,
                'disk' => $document->disk,
                'path' => $document->path,
            ]);

            throw FinancialDocumentAltered::make();
        }

        return $pdf;
    }

    /**
     * Archives a document whose first attempt failed. An archived PDF is never replaced.
     */
    public function retry(FinancialDocument $document, FinancialDocumentGenerator $generator): FinancialDocument
    {
        if ($document->isStored()) {
            throw FinancialDocumentAlreadyArchived::for($document);
        }

        $documentable = $document->documentable()->firstOrFail();

        if (! $documentable instanceof IssuableDocument) {
            throw new RuntimeException('Type de document non pris en charge.');
        }

        $pdf = $documentable->generatePdf($generator);

        $document->update([
            'status' => FinancialDocumentStatus::Pending,
            'sha256' => hash('sha256', $pdf),
            'error' => null,
            'generated_at' => now(),
        ]);

        $this->store($document->id, $pdf);

        return $document->refresh();
    }
}
