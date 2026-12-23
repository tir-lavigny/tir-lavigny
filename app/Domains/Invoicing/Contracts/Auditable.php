<?php

namespace App\Domains\Invoicing\Contracts;

use App\Domains\Invoicing\Models\InvoicingAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A model whose changes are kept in the invoicing audit trail.
 *
 * @phpstan-require-extends Model
 */
interface Auditable
{
    /**
     * Audited columns and the label shown in the history.
     *
     * @return array<string, string>
     */
    public static function auditedAttributes(): array;

    /**
     * Text shown in the history for a value that is meaningless on its own, such as a foreign key.
     */
    public static function describeAuditedValue(string $attribute, mixed $value): ?string;

    /**
     * @return MorphMany<InvoicingAuditLog, covariant Model>
     */
    public function auditLogs(): MorphMany;
}
