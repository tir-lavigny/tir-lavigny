<?php

namespace App\Domains\Invoicing\Models;

use App\Domains\Invoicing\Enums\PaymentMethod;
use App\Models\Concerns\HasMoneyColumns;
use App\Models\User;
use Database\Factories\Domains\Invoicing\Models\CreditNoteRefundFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property PaymentMethod $payment_method
 * @property string $amount
 * @property int $amount_cents
 * @property Carbon $refund_date
 * @property Carbon|null $reversed_at
 */
class CreditNoteRefund extends Model
{
    /** @use HasFactory<CreditNoteRefundFactory> */
    use HasFactory, HasMoneyColumns;

    protected $fillable = [
        'credit_note_id',
        'amount',
        'amount_cents',
        'refund_date',
        'payment_method',
        'reference',
        'notes',
        'idempotency_key',
        'reversed_at',
        'reversed_by',
        'reversal_reason',
        'created_by',
    ];

    protected $hidden = ['amount_cents', 'idempotency_key'];

    protected $appends = ['amount', 'payment_method_label'];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'refund_date' => 'date',
            'payment_method' => PaymentMethod::class,
            'reversed_at' => 'datetime',
        ];
    }

    /** @return Attribute<string|null, array<string, int|null>> */
    protected function amount(): Attribute
    {
        return $this->moneyAttribute('amount');
    }

    /**
     * @return BelongsTo<CreditNote, $this>
     */
    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function isReversed(): bool
    {
        return $this->reversed_at !== null;
    }

    public function getPaymentMethodLabelAttribute(): string
    {
        return $this->payment_method->label();
    }

    protected static function booted(): void
    {
        static::updating(function (CreditNoteRefund $refund): void {
            $allowed = ['reversed_at', 'reversed_by', 'reversal_reason', 'updated_at'];

            if ($refund->getOriginal('reversed_at') !== null || array_diff(array_keys($refund->getDirty()), $allowed) !== []) {
                throw new LogicException('Credit note refunds can only be reversed once.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('Credit note refunds cannot be deleted.');
        });
    }
}
