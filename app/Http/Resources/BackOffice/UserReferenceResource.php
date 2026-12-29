<?php

namespace App\Http\Resources\BackOffice;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * @property-read User $resource
 */
class UserReferenceResource extends PageResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            'id' => $user->id,
            'name' => $user->name,
        ];
    }
}
