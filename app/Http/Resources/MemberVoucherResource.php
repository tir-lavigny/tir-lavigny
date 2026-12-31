<?php

namespace App\Http\Resources;

use App\Domains\Register\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A voucher with the ticket it was used on, if any.
 *
 * @property-read Voucher $resource
 */
class MemberVoucherResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $usage = $this->resource->ticketItems->first();

        return [
            'id' => $this->id,
            'discount_percent' => $this->discount_percent,
            'discount_fixed' => $this->discount_fixed,
            'product_id' => $this->product_id,
            'product_name' => $this->resource->product->name,
            'ticket_id' => $usage?->ticket_id,
            'used_at' => $usage?->ticket->sold_at,
        ];
    }
}
