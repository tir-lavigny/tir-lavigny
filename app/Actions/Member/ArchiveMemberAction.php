<?php

namespace App\Actions\Member;

use App\Models\Member;
use App\Services\MemberSyncService;
use App\Services\MemberVouchersInterface;
use Illuminate\Support\Facades\DB;

class ArchiveMemberAction
{
    public function __construct(
        private readonly MemberSyncService $sync,
        private readonly MemberVouchersInterface $vouchers,
    ) {}

    /** @return array{success: bool, error: string|null} */
    public function execute(Member $member, bool $deleteUnusedVouchers): array
    {
        DB::transaction(function () use ($member, $deleteUnusedVouchers): void {
            if ($deleteUnusedVouchers) {
                $this->vouchers->deleteUnused($member);
            }

            $member->delete();
        });

        return $this->sync->push($member);
    }
}
