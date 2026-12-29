<?php

namespace App\Domains\Invoicing\Enums;

enum FinancialDocumentType: string
{
    case Invoice = 'invoice';
    case CreditNote = 'credit_note';
    case CreditNoteReversal = 'credit_note_reversal';

    public function formatNumber(int $year, int $number): string
    {
        $prefix = match ($this) {
            self::Invoice => '',
            self::CreditNote => 'CN-',
            self::CreditNoteReversal => 'CNR-',
        };

        return sprintf('%s%d-%04d', $prefix, $year, $number);
    }

    public function archiveDirectory(): string
    {
        return match ($this) {
            self::Invoice => 'invoices',
            self::CreditNote => 'credit-notes',
            self::CreditNoteReversal => 'credit-note-reversals',
        };
    }
}
