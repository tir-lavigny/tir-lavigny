<?php

namespace App\Domains\MembershipFees\Providers;

use App\Domains\MembershipFees\Models\MembershipFeeCampaign;
use App\Domains\MembershipFees\Models\MembershipFeeType;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class MembershipFeesServiceProvider extends ServiceProvider
{
    /**
     * Names stored in the polymorphic columns of the invoicing module.
     */
    private const MORPH_MAP = [
        'membership_fee_campaign' => MembershipFeeCampaign::class,
        'membership_fee_type' => MembershipFeeType::class,
    ];

    public function boot(): void
    {
        Relation::morphMap(self::MORPH_MAP);
    }
}
