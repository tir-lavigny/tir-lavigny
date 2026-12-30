<?php

namespace App\Domains\Invoicing\Models;

use App\Domains\Invoicing\Contracts\Auditable;
use App\Domains\Invoicing\Enums\Currency;
use App\Domains\Invoicing\Enums\PaymentMethod;
use App\Domains\Invoicing\Models\Concerns\HasAuditTrail;
use App\LogsActivity;
use App\Models\Concerns\HasMoneyColumns;
use App\Models\User;
use Database\Factories\Domains\Invoicing\Models\PaymentFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $amount
 * @property int $amount_cents
 * @property int|null $billing_customer_id
 * @property Currency $currency
 * @property PaymentMethod $method
 * @property Carbon|null $payment_date
 * @property Carbon|null $voided_at
 * @property BillingCustomer|null $billingCustomer
 * @property User|null $creator
 * @property User|null $voider
 */
class Payment extends Model implements Auditable
{
    /** @use HasFactory<PaymentFactory> */
    use HasAuditTrail, HasFactory, HasMoneyColumns, LogsActivity;

    protected $fillable = [
        'billing_customer_id',
        'amount',
        'amount_cents',
        'currency',
        'method',
        'payment_date',
        'reference',
        'notes',
        'created_by',
        'idempotency_key',
        'voided_at',
        'voided_by',
        'void_reason',
    ];

    protected $hidden = ['amount_cents', 'idempotency_key'];

    protected $appends = ['amount', 'method_label'];

    /**
     * @return array<string, string>
     */
    public static function auditedAttributes(): array
    {
        return [
            'billing_customer_id' => 'Client',
            'amount_cents' => 'Montant',
            'method' => 'Moyen de paiement',
            'payment_date' => 'Date du paiement',
            'reference' => 'Référence',
            'notes' => 'Notes',
            'void_reason' => 'Motif d’annulation',
        ];
    }

    public static function describeAuditedValue(string $attribute, mixed $value): ?string
    {
        if ($attribute !== 'billing_customer_id') {
            return null;
        }

        return BillingCustomer::query()->whereKey($value)->first()?->displayName() ?? 'Client supprimé';
    }

    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'method' => PaymentMethod::class,
            'payment_date' => 'date',
            'amount_cents' => 'integer',
            'voided_at' => 'datetime',
        ];
    }

    /** @return Attribute<string|null, array<string, int|null>> */
    protected function amount(): Attribute
    {
        return $this->moneyAttribute('amount');
    }

    /** The activity log of older payments holds the class name, not the short name of the morph map. */
    protected function getActivityModel(): string
    {
        return self::class;
    }

    public function getMethodLabelAttribute(): string
    {
        return $this->method->label();
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * @param  Builder<Payment>  $query
     */
    public function scopeAllocationStatus(Builder $query, string $status): void
    {
        if ($status === 'unallocated') {
            $query->whereDoesntHave(
                'allocations',
                fn (Builder $query) => $query->whereNull('reversed_at'),
            );

            return;
        }

        if (! in_array($status, ['partially_allocated', 'fully_allocated'], true)) {
            return;
        }

        $subquery = InvoicePayment::query()
            ->select('invoice_payments.payment_id')
            ->join('payments', 'payments.id', '=', 'invoice_payments.payment_id')
            ->whereNull('invoice_payments.reversed_at')
            ->groupBy('invoice_payments.payment_id', 'payments.amount_cents');

        if ($status === 'partially_allocated') {
            $subquery
                ->havingRaw('SUM(invoice_payments.amount_cents) > 0')
                ->havingRaw('SUM(invoice_payments.amount_cents) < payments.amount_cents');
        } else {
            $subquery->havingRaw('SUM(invoice_payments.amount_cents) >= payments.amount_cents');
        }

        $query->whereIn('payments.id', $subquery);
    }

    /**
     * @return BelongsTo<BillingCustomer, $this>
     */
    public function billingCustomer(): BelongsTo
    {
        return $this->belongsTo(BillingCustomer::class);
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
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasMany<InvoicePayment, $this>
     */
    public function allocations(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->latest('created_at')->latest('id');
    }

    /**
     * @return BelongsToMany<Invoice, $this>
     */
    public function invoices(): BelongsToMany
    {
        return $this->belongsToMany(Invoice::class, 'invoice_payments')
            ->wherePivotNull('reversed_at')
            ->withPivot(['amount_cents', 'reversed_at'])
            ->withTimestamps();
    }
}
