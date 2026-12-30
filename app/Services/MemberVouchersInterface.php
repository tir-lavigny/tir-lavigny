<?php

namespace App\Services;

use App\Models\Member;

/**
 * What the rest of the application may do with the vouchers of a member without knowing the register.
 */
interface MemberVouchersInterface
{
    /**
     * Creates the vouchers offered to every active member for the current season.
     *
     * @return array{created: int, missing: array<int, string>} missing: names of the products that do not exist.
     */
    public function createBaseVouchers(Member $member): array;

    /**
     * @return int Number of deleted vouchers.
     */
    public function deleteUnused(Member $member): int;
}
