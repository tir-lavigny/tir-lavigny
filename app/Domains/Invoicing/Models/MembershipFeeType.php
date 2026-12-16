<?php

namespace App\Domains\Invoicing\Models;

use App\Domains\Invoicing\Models\Concerns\HasAuditTrail;
use App\Domains\Invoicing\Policies\MembershipFeeTypePolicy;
use App\MemberStatus;
use App\Models\Concerns\HasMoneyColumns;
use Database\Factories\Domains\Invoicing\Models\MembershipFeeTypeFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $amount
 * @property int $amount_cents
 * @property MemberStatus|null $member_status
 */
#[UsePolicy(MembershipFeeTypePolicy::class)]
class MembershipFeeType extends Model
{
    /** @use HasFactory<MembershipFeeTypeFactory> */
    use HasAuditTrail, HasFactory, HasMoneyColumns;

    protected $fillable = [
        'name',
        'member_status',
        'description',
        'amount',
        'amount_cents',
    ];

    protected $hidden = ['amount_cents'];

    protected $appends = ['amount'];

    /**
     * @return array<string, string>
     */
    public static function auditedAttributes(): array
    {
        return [
            'name' => 'Nom',
            'member_status' => 'Statut du membre',
            'amount_cents' => 'Montant',
            'description' => 'Description',
        ];
    }

    protected function casts(): array
    {
        return [
            'member_status' => MemberStatus::class,
            'amount_cents' => 'integer',
        ];
    }

    /** @return Attribute<string|null, array<string, int|null>> */
    protected function amount(): Attribute
    {
        return $this->moneyAttribute('amount');
    }
}
