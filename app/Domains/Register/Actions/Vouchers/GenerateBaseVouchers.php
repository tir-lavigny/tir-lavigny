<?php

namespace App\Domains\Register\Actions\Vouchers;

use App\Domains\Register\Models\Season;
use App\Domains\Register\Services\BaseVoucherPackage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GenerateBaseVouchers
{
    public function __construct(
        private readonly BaseVoucherPackage $package,
    ) {}

    public function execute(Season $season): void
    {
        $products = $this->package->products();
        $plan = $this->package->plan($season, $products);
        $created = 0;

        DB::transaction(function () use ($plan, $products, $season, &$created): void {
            foreach ($plan as $memberPlan) {
                foreach ($memberPlan['vouchers'] as $voucherPlan) {
                    for ($i = 0; $i < $voucherPlan['count']; $i++) {
                        $this->package->createVoucher($memberPlan['member_id'], $season, $products[$voucherPlan['product_name']]);
                        $created++;
                    }
                }
            }
        });

        Log::info('Base vouchers generated', [
            'season_id' => $season->id,
            'created' => $created,
            'members_with_plan' => count($plan),
        ]);
    }
}
