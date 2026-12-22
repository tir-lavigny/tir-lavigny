<?php

namespace App\Domains\Invoicing\Models;

use App\Domains\Invoicing\Contracts\Auditable;
use App\Domains\Invoicing\Enums\BillingCustomerType;
use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Models\Concerns\HasAuditTrail;
use App\Domains\Invoicing\Policies\BillingCustomerPolicy;
use App\Models\Member;
use App\Traits\SearchesAccentInsensitively;
use Database\Factories\Domains\Invoicing\Models\BillingCustomerFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property BillingCustomerType $type
 * @property InvoiceDeliveryMethod $preferred_invoice_delivery
 * @property bool $sync_with_member
 * @property Carbon|null $last_synced_at
 * @property Carbon|null $closed_at
 */
#[UsePolicy(BillingCustomerPolicy::class)]
class BillingCustomer extends Model implements Auditable
{
    /** @use HasFactory<BillingCustomerFactory> */
    use HasAuditTrail, HasFactory, SearchesAccentInsensitively;

    protected $fillable = [
        'member_id',
        'type',
        'first_name',
        'last_name',
        'organization_name',
        'address',
        'postal_code',
        'city',
        'country',
        'email',
        'phone',
        'preferred_invoice_delivery',
        'sync_with_member',
        'last_synced_at',
        'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    public static function auditedAttributes(): array
    {
        return [
            'type' => 'Type',
            'first_name' => 'Prénom',
            'last_name' => 'Nom',
            'organization_name' => 'Organisation',
            'address' => 'Adresse',
            'postal_code' => 'Code postal',
            'city' => 'Ville',
            'country' => 'Pays',
            'email' => 'Email',
            'phone' => 'Téléphone',
            'preferred_invoice_delivery' => 'Mode d’envoi préféré',
            'sync_with_member' => 'Synchronisation avec le membre',
            'closed_at' => 'Clôturé le',
        ];
    }

    /**
     * A customer can only be deleted when nothing was billed: their personal data must not survive in
     * the history.
     */
    protected static function booted(): void
    {
        static::deleted(fn (BillingCustomer $billingCustomer) => $billingCustomer->purgeAuditLogs());
    }

    protected function casts(): array
    {
        return [
            'type' => BillingCustomerType::class,
            'preferred_invoice_delivery' => InvoiceDeliveryMethod::class,
            'sync_with_member' => 'boolean',
            'last_synced_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /**
     * @param  Builder<BillingCustomer>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    /**
     * Sorts by the name shown on screen, see displayName().
     *
     * @param  Builder<BillingCustomer>  $query
     */
    public function scopeOrderByDisplayName(Builder $query): void
    {
        $driver = $this->driverName($query);
        $firstName = $this->accentInsensitiveExpression('first_name', $driver);
        $lastName = $this->accentInsensitiveExpression('last_name', $driver);
        $organizationName = $this->accentInsensitiveExpression('organization_name', $driver);

        $this->registerSqliteUnaccent($query);

        $query
            ->orderByRaw("CASE WHEN type = ? THEN {$organizationName} ELSE {$firstName} END", [BillingCustomerType::Organization->value])
            ->orderByRaw("CASE WHEN type = ? THEN NULL ELSE {$lastName} END", [BillingCustomerType::Organization->value])
            ->orderBy('id');
    }

    /**
     * Members that can be invoiced but do not have a billing customer yet.
     *
     * @return Builder<Member>
     */
    public static function membersWithoutBillingCustomer(): Builder
    {
        return Member::query()
            ->whereNull('anonymized_at')
            ->whereNotIn('id', self::query()->whereNotNull('member_id')->select('member_id'))
            ->orderByName();
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /**
     * A closed customer cannot be invoiced any more. Their existing invoices can still be paid,
     * credited and reminded.
     */
    public function close(): void
    {
        $this->update(['closed_at' => now(), 'sync_with_member' => false]);
    }

    /**
     * The preferred delivery method, or the post for a customer without email.
     */
    public function usualDeliveryMethod(): InvoiceDeliveryMethod
    {
        return filled($this->email) ? $this->preferred_invoice_delivery : InvoiceDeliveryMethod::Postal;
    }

    public function displayName(): string
    {
        if ($this->type === BillingCustomerType::Organization) {
            return (string) $this->organization_name;
        }

        return trim($this->first_name.' '.$this->last_name);
    }
}
