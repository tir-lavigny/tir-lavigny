<?php

namespace App\Domains\Register\Services;

use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use App\Models\User;
use App\Services\MemberDataOwnerInterface;

/**
 * Vouchers and tickets on a member deletion. A voucher used on a ticket, even a refunded one, is kept.
 */
class RegisterMemberData implements MemberDataOwnerInterface
{
    public function mustKeepMember(Member $member): bool
    {
        return $member->vouchers()->withTrashed()->exists()
            || $member->tickets()->withTrashed()->exists();
    }

    public function eraseMemberData(Member $member, User $actor): void
    {
        $member->vouchers()
            ->withTrashed()
            ->whereDoesntHave('ticketItems', fn ($query) => $query->withTrashed())
            ->get()
            ->each(fn (Voucher $voucher) => $voucher->forceDelete());
    }
}
