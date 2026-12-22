<?php

namespace App\Domains\Invoicing\Models\Concerns;

use App\Domains\Invoicing\Contracts\Auditable;
use App\Domains\Invoicing\Models\InvoicingAuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;

/**
 * Records every change of the audited attributes, in the same transaction as the change itself.
 *
 * @mixin Model
 *
 * @phpstan-require-implements Auditable
 */
trait HasAuditTrail
{
    public static function bootHasAuditTrail(): void
    {
        static::created(fn (self $model) => $model->writeAuditLog('created'));
        static::deleted(fn (self $model) => $model->writeAuditLog('deleted'));
        static::updated(function (self $model): void {
            $changes = [];

            foreach (array_intersect_key($model->getChanges(), static::auditedAttributes()) as $attribute => $value) {
                $changes[$attribute] = ['old' => $model->getRawOriginal($attribute), 'new' => $value];
            }

            if ($changes !== []) {
                $model->writeAuditLog('updated', $changes);
            }
        });
    }

    public static function describeAuditedValue(string $attribute, mixed $value): ?string
    {
        return null;
    }

    /**
     * @return MorphMany<InvoicingAuditLog, $this>
     */
    public function auditLogs(): MorphMany
    {
        return $this->morphMany(InvoicingAuditLog::class, 'auditable')->latest('created_at')->latest('id');
    }

    /**
     * Erases the history for data protection reasons. The query builder bypasses the append-only guard.
     */
    public function purgeAuditLogs(): void
    {
        $this->auditLogs()->toBase()->delete();
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>|null  $changes
     */
    private function writeAuditLog(string $action, ?array $changes = null): void
    {
        $this->auditLogs()->create([
            'user_id' => Auth::id(),
            'action' => $action,
            'changes' => $changes,
        ]);
    }
}
