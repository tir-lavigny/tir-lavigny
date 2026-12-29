<?php

namespace App\Domains\Register\Actions\Vouchers;

use App\Domains\Register\Models\Season;
use App\Domains\Register\Services\BaseVoucherPackage;
use App\MemberStatus;
use App\Models\Member;
use Illuminate\Support\Facades\Log;

class GenerateMemberBaseVouchers
{
    public function __construct(
        private readonly BaseVoucherPackage $package,
    ) {}

    /**
     * @param  Season|null  $season  The current season by default.
     * @return array{created: int, missing: array<int, string>}
     */
    public function execute(Member $member, ?Season $season = null): array
    {
        $result = ['created' => 0, 'missing' => []];

        if ($member->status !== MemberStatus::ACTIVE) {
            Log::info('Base vouchers skipped for non-active member', [
                'member_id' => $member->id,
                'status' => $member->status->value,
            ]);

            return $result;
        }

        $season ??= Season::current()->first();

        if (! $season) {
            Log::warning('Base vouchers skipped because no active season exists', [
                'member_id' => $member->id,
            ]);

            return $result;
        }

        foreach (BaseVoucherPackage::COUNTS as $productName => $requiredCount) {
            $product = $this->package->findProduct($productName);

            if (! $product) {
                $result['missing'][] = $productName;

                continue;
            }

            $missing = $this->package->missingCount($member, $season, $product, $requiredCount);

            for ($i = 0; $i < $missing; $i++) {
                $this->package->createVoucher($member->id, $season, $product);
                $result['created']++;
            }
        }

        Log::info('Base vouchers generated for member', [
            'member_id' => $member->id,
            'season_id' => $season->id,
            'created' => $result['created'],
            'missing' => $result['missing'],
        ]);

        return $result;
    }
}
