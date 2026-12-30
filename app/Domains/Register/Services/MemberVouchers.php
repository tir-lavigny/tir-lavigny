<?php

namespace App\Domains\Register\Services;

use App\Domains\Register\Actions\Vouchers\GenerateMemberBaseVouchers;
use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use App\Services\MemberVouchersInterface;
use Illuminate\Support\Facades\DB;

class MemberVouchers implements MemberVouchersInterface
{
    public function __construct(
        private readonly GenerateMemberBaseVouchers $generateBaseVouchers,
    ) {}

    public function createBaseVouchers(Member $member): array
    {
        return $this->generateBaseVouchers->execute($member);
    }

    public function deleteUnused(Member $member): int
    {
        return DB::transaction(function () use ($member): int {
            $vouchers = $member->vouchers()
                ->whereDoesntHave('ticketItems')
                ->get();

            $vouchers->each(fn (Voucher $voucher) => $voucher->delete());

            return $vouchers->count();
        });
    }
}
