<?php

namespace App\Domains\Invoicing\Models;

use App\Domains\Invoicing\Enums\FinancialDocumentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property FinancialDocumentStatus $status
 * @property Carbon $generated_at
 * @property Carbon|null $archived_at
 * @property-read bool $can_retry
 */
class FinancialDocument extends Model
{
    protected $fillable = [
        'documentable_type',
        'documentable_id',
        'status',
        'disk',
        'path',
        'sha256',
        'error',
        'generated_at',
        'archived_at',
    ];

    /** A document is archived within seconds: one still pending after this delay was interrupted. */
    public const PENDING_GRACE_MINUTES = 5;

    protected $appends = ['can_retry'];

    protected function casts(): array
    {
        return [
            'status' => FinancialDocumentStatus::class,
            'generated_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isStored(): bool
    {
        return $this->status === FinancialDocumentStatus::Stored;
    }

    public function isRetryable(): bool
    {
        return match ($this->status) {
            FinancialDocumentStatus::Failed => true,
            FinancialDocumentStatus::Pending => $this->generated_at->lte($this->pendingCutoff()),
            FinancialDocumentStatus::Stored => false,
        };
    }

    /**
     * @param  Builder<FinancialDocument>  $query
     */
    public function scopeRetryable(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', FinancialDocumentStatus::Failed->value)
            ->orWhere(fn (Builder $query) => $query
                ->where('status', FinancialDocumentStatus::Pending->value)
                ->where('generated_at', '<=', $this->pendingCutoff())));
    }

    /** @return Attribute<bool, never> */
    protected function canRetry(): Attribute
    {
        return Attribute::make(get: fn (): bool => $this->isRetryable());
    }

    private function pendingCutoff(): Carbon
    {
        return now()->subMinutes(self::PENDING_GRACE_MINUTES);
    }
}
