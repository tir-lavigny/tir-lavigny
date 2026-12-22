<?php

namespace App\Domains\Invoicing\Services;

use App\Domains\Invoicing\Contracts\Auditable;
use App\Domains\Invoicing\Models\InvoicingAuditLog;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

class AuditTrailPresenter
{
    private const LIMIT = 50;

    /**
     * @return array<int, array{
     *     id: int,
     *     action_label: string,
     *     user_name: string|null,
     *     created_at: string,
     *     changes: array<int, array{label: string, old: string, new: string}>
     * }>
     */
    public function present((Auditable&Model)|null $model): array
    {
        if ($model === null) {
            return [];
        }

        return $model->auditLogs()
            ->with('user')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (InvoicingAuditLog $log): array => [
                'id' => $log->id,
                'action_label' => match ($log->action) {
                    'created' => 'Création',
                    'updated' => 'Modification',
                    'deleted' => 'Suppression',
                    default => $log->action,
                },
                'user_name' => $log->user?->name,
                'created_at' => $log->created_at->toISOString(),
                'changes' => $this->changes($model, $log),
            ])
            ->all();
    }

    /**
     * @return array<int, array{label: string, old: string, new: string}>
     */
    private function changes(Auditable&Model $model, InvoicingAuditLog $log): array
    {
        $labels = $model::auditedAttributes();
        $changes = [];

        foreach ($log->changes ?? [] as $attribute => $change) {
            $changes[] = [
                'label' => $labels[$attribute] ?? $attribute,
                'old' => $this->format($model, $attribute, $change['old']),
                'new' => $this->format($model, $attribute, $change['new']),
            ];
        }

        return $changes;
    }

    private function format(
        Auditable&Model $model,
        string $attribute,
        mixed $rawValue,
    ): string {
        if ($rawValue === null || $rawValue === '') {
            return '—';
        }

        $description = $model::describeAuditedValue($attribute, $rawValue);

        if ($description !== null) {
            return $description;
        }

        if (str_ends_with($attribute, '_cents')) {
            return 'CHF '.Money::fromCents((int) $rawValue);
        }

        $value = $model->newInstance()->setRawAttributes([$attribute => $rawValue])->getAttribute($attribute);

        return match (true) {
            is_bool($value) => $value ? 'Oui' : 'Non',
            $value instanceof DateTimeInterface => $value->format('d.m.Y'),
            is_object($value) && method_exists($value, 'label') => $value->label(),
            default => (string) $value,
        };
    }
}
