<?php

namespace App\Services;

use App\Models\Member;
use App\Models\User;

/**
 * A part of the application holding data about members, consulted when a member is deleted for good.
 * Implementations are tagged with this interface in a service provider and called in that order.
 */
interface MemberDataOwnerInterface
{
    /**
     * Whether records that must be kept refer to the member, who is then anonymized instead of deleted.
     */
    public function mustKeepMember(Member $member): bool;

    /**
     * Erases what does not have to be kept. Runs in the transaction that deletes or anonymizes the member.
     */
    public function eraseMemberData(Member $member, User $actor): void;
}
