<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Enums\FinancialDocumentType;
use App\Domains\Invoicing\Exceptions\DocumentNumberSequenceExhausted;
use App\Domains\Invoicing\Models\DocumentSequence;
use Illuminate\Support\Facades\DB;

class DocumentNumberGenerator
{
    private const LAST_AVAILABLE_NUMBER = 9999;

    /**
     * The row is created or incremented in a single statement. Looking it up with a
     * lock first would deadlock two issuances that both start a new year.
     */
    public function allocate(FinancialDocumentType $type, int $year): string
    {
        return DB::transaction(function () use ($type, $year): string {
            DocumentSequence::query()->upsert(
                [['type' => $type->value, 'year' => $year, 'last_number' => 1]],
                ['type', 'year'],
                ['last_number' => DB::raw('document_sequences.last_number + 1')],
            );

            $number = DocumentSequence::query()
                ->where('type', $type)
                ->where('year', $year)
                ->firstOrFail()
                ->last_number;

            if ($number > self::LAST_AVAILABLE_NUMBER) {
                throw DocumentNumberSequenceExhausted::forYear($year);
            }

            return $type->formatNumber($year, $number);
        });
    }
}
