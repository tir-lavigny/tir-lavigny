<?php

namespace Database\Factories\Domains\Invoicing\Models;

use App\Domains\Invoicing\Enums\FinancialDocumentType;
use App\Domains\Invoicing\Models\DocumentSequence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentSequence>
 */
class DocumentSequenceFactory extends Factory
{
    protected $model = DocumentSequence::class;

    public function definition(): array
    {
        return [
            'type' => FinancialDocumentType::Invoice,
            'year' => now()->year,
            'last_number' => 0,
        ];
    }
}
