<?php

namespace App\Http\Resources\BackOffice;

use App\Models\Member;
use Illuminate\Http\Request;

/**
 * @property-read Member $resource
 */
class MemberReferenceResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $member = $this->resource;

        return [
            'id' => $member->id,
            'name' => trim($member->first_name.' '.$member->last_name),
            'email' => $member->email,
        ];
    }
}
