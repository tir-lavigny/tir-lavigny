<?php

namespace Tests\Unit\Services;

use App\Domains\Invoicing\Enums\FinancialDocumentType;
use App\Domains\Invoicing\Exceptions\DocumentNumberSequenceExhausted;
use App\Domains\Invoicing\Models\DocumentSequence;
use App\Domains\Invoicing\Services\DocumentNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentNumberGeneratorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{FinancialDocumentType, string}>
     */
    public static function documentTypes(): array
    {
        return [
            'invoice' => [FinancialDocumentType::Invoice, ''],
            'credit note' => [FinancialDocumentType::CreditNote, 'CN-'],
            'credit note reversal' => [FinancialDocumentType::CreditNoteReversal, 'CNR-'],
        ];
    }

    #[DataProvider('documentTypes')]
    public function test_allocates_sequential_numbers_per_year(FinancialDocumentType $type, string $prefix): void
    {
        $generator = app(DocumentNumberGenerator::class);

        $this->assertSame("{$prefix}2027-0001", $generator->allocate($type, 2027));
        $this->assertSame("{$prefix}2027-0002", $generator->allocate($type, 2027));
        $this->assertSame("{$prefix}2028-0001", $generator->allocate($type, 2028));
        $this->assertSame("{$prefix}2027-0003", $generator->allocate($type, 2027));
    }

    public function test_each_document_type_has_its_own_sequence(): void
    {
        $generator = app(DocumentNumberGenerator::class);
        $generator->allocate(FinancialDocumentType::Invoice, 2027);
        $generator->allocate(FinancialDocumentType::Invoice, 2027);

        $this->assertSame('CN-2027-0001', $generator->allocate(FinancialDocumentType::CreditNote, 2027));
        $this->assertSame('CNR-2027-0001', $generator->allocate(FinancialDocumentType::CreditNoteReversal, 2027));
    }

    public function test_rejects_sequence_overflow(): void
    {
        $sequence = DocumentSequence::factory()->create(['year' => 2027, 'last_number' => 9999]);

        try {
            app(DocumentNumberGenerator::class)->allocate(FinancialDocumentType::Invoice, 2027);
            $this->fail('The exhausted sequence was accepted.');
        } catch (DocumentNumberSequenceExhausted) {
            $this->assertSame(9999, $sequence->refresh()->last_number);
        }
    }
}
