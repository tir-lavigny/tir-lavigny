<?php

namespace App\Http\Resources\BackOffice\MembershipFees;

use App\Domains\MembershipFees\Models\MembershipFeeType;
use App\Http\Resources\BackOffice\PageResource;
use Illuminate\Http\Request;

/**
 * @property-read MembershipFeeType $resource
 */
class MembershipFeeTypeResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $feeType = $this->resource;

        return [
            'id' => $feeType->id,
            'name' => $feeType->name,
            'member_status' => $feeType->member_status,
            'is_active' => $feeType->is_active,
            'description' => $feeType->description,
            'amount' => $feeType->amount,
        ];
    }
}
