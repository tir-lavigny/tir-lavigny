<?php

namespace App\Domains\Invoicing\Models;

use App\Domains\Invoicing\Enums\FinancialDocumentType;
use Database\Factories\Domains\Invoicing\Models\DocumentSequenceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DocumentSequence extends Model
{
    /** @use HasFactory<DocumentSequenceFactory> */
    use HasFactory;

    protected $fillable = [
        'type',
        'year',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'type' => FinancialDocumentType::class,
            'year' => 'integer',
            'last_number' => 'integer',
        ];
    }
}
