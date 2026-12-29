<?php

namespace App\Domains\MembershipFees\Models;

use App\Domains\Invoicing\Contracts\Auditable;
use App\Domains\Invoicing\Models\Concerns\HasAuditTrail;
use App\Domains\MembershipFees\Policies\MembershipFeeTypePolicy;
use App\MemberStatus;
use App\Models\Concerns\HasMoneyColumns;
use Database\Factories\Domains\MembershipFees\Models\MembershipFeeTypeFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $amount
 * @property int $amount_cents
 * @property MemberStatus|null $member_status
 * @property bool $is_active
 */
#[UsePolicy(MembershipFeeTypePolicy::class)]
class MembershipFeeType extends Model implements Auditable
{
    /** @use HasFactory<MembershipFeeTypeFactory> */
    use HasAuditTrail, HasFactory, HasMoneyColumns;

    protected $fillable = [
        'name',
        'member_status',
        'is_active',
        'description',
        'amount',
        'amount_cents',
    ];

    protected $hidden = ['amount_cents', 'active_member_status'];

    protected $appends = ['amount'];

    /**
     * @return array<string, string>
     */
    public static function auditedAttributes(): array
    {
        return [
            'name' => 'Nom',
            'member_status' => 'Statut du membre',
            'is_active' => 'Actif',
            'amount_cents' => 'Montant',
            'description' => 'Description',
        ];
    }

    protected function casts(): array
    {
        return [
            'member_status' => MemberStatus::class,
            'is_active' => 'boolean',
            'amount_cents' => 'integer',
        ];
    }

    /**
     * @param  Builder<MembershipFeeType>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @return Attribute<string|null, array<string, int|null>> */
    protected function amount(): Attribute
    {
        return $this->moneyAttribute('amount');
    }
}
