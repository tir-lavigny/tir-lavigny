<?php

namespace App\Actions\Member;

use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use Illuminate\Support\Facades\DB;

class DeleteUnusedMemberVouchersAction
{
    public function execute(Member $member): int
    {
        return DB::transaction(function () use ($member): int {
            $vouchers = $member->vouchers()
                ->whereDoesntHave('ticketItems', fn ($query) => $query->withTrashed())
                ->get();

            $vouchers->each(fn (Voucher $voucher) => $voucher->delete());

            return $vouchers->count();
        });
    }
}
