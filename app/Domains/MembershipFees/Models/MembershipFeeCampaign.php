<?php

namespace App\Domains\MembershipFees\Models;

use App\Domains\Invoicing\Models\Invoice;
use App\Domains\MembershipFees\Actions\HandleDeletedCampaignDraft;
use App\Domains\Invoicing\Contracts\InvoiceSource;
use App\Domains\MembershipFees\Enums\CampaignMemberStatus;
use App\Domains\Invoicing\Enums\InvoiceStatus;
use App\Domains\MembershipFees\Enums\MembershipFeeCampaignStatus;
use App\Domains\MembershipFees\Policies\MembershipFeeCampaignPolicy;
use App\Models\User;
use Database\Factories\Domains\MembershipFees\Models\MembershipFeeCampaignFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property MembershipFeeCampaignStatus $status
 * @property Carbon $issue_date
 * @property Carbon $due_date
 * @property Carbon|null $issuing_started_at
 * @property int $year
 * @property string $name
 */
#[UsePolicy(MembershipFeeCampaignPolicy::class)]
class MembershipFeeCampaign extends Model implements InvoiceSource
{
    /** @use HasFactory<MembershipFeeCampaignFactory> */
    use HasFactory;

    /** After this delay an issuance is considered lost and can be started again. */
    public const ISSUING_TIMEOUT_MINUTES = 60;

    protected $fillable = [
        'year',
        'name',
        'issue_date',
        'due_date',
        'status',
        'issuing_started_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'issue_date' => 'date',
            'due_date' => 'date',
            'status' => MembershipFeeCampaignStatus::class,
            'issuing_started_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<MembershipFeeCampaignMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(MembershipFeeCampaignMember::class);
    }

    /**
     * @return MorphMany<Invoice, $this>
     */
    public function invoices(): MorphMany
    {
        return $this->morphMany(Invoice::class, 'source');
    }

    /**
     * @return HasMany<MembershipFeeCampaignActivityLog, $this>
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(MembershipFeeCampaignActivityLog::class)->latest('created_at')->latest('id');
    }

    /**
     * @return HasMany<MembershipFeeCampaignMember, $this>
     */
    public function includedMembers(): HasMany
    {
        return $this->members()->where('status', '!=', CampaignMemberStatus::Excluded->value);
    }

    public function invoiceSourceLabel(): string
    {
        return "Campagne de cotisations « {$this->name} »";
    }

    public function invoiceSourceUrl(): string
    {
        return route('bo.invoicing.membership-fee-campaigns.show', $this);
    }

    public function draftInvoiceDeleted(Invoice $invoice, User $actor): void
    {
        app(HandleDeletedCampaignDraft::class)->execute($this, $invoice, $actor);
    }

    public function hasPendingMembers(): bool
    {
        return $this->includedMembers()->where('status', CampaignMemberStatus::Pending->value)->exists();
    }

    public function hasUninvoicedMembers(): bool
    {
        return $this->includedMembers()->whereNull('invoice_id')->exists();
    }

    public function hasDraftInvoices(): bool
    {
        return $this->invoices()->where('status', InvoiceStatus::Draft->value)->exists();
    }

    public function isIssuing(): bool
    {
        return $this->issuing_started_at !== null
            && $this->issuing_started_at->greaterThan(now()->subMinutes(self::ISSUING_TIMEOUT_MINUTES));
    }

    public function isReopenable(): bool
    {
        return in_array($this->status, [
            MembershipFeeCampaignStatus::Invoiced,
            MembershipFeeCampaignStatus::Issued,
        ], true);
    }

    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }
}
