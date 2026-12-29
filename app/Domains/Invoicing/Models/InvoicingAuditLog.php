<?php

namespace App\Domains\Invoicing\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Permanent history of the records that have no dedicated journal. Unlike the general activity log,
 * it is never pruned.
 *
 * @property string $action
 * @property array<string, array{old: mixed, new: mixed}>|null $changes
 * @property Carbon $created_at
 * @property User|null $user
 */
class InvoicingAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'auditable_type',
        'auditable_id',
        'user_id',
        'action',
        'changes',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Invoicing audit logs cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Invoicing audit logs cannot be deleted.');
        });
    }
}
