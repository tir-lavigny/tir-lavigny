<?php

namespace App\Http\Resources;

use App\Domains\Catalog\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read Product $resource
 */
class ProductResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'picture' => $this->picture,
            'unit_price' => $this->unit_price,
            'allows_custom_price' => $this->allows_custom_price,
            'is_stockable' => $this->is_stockable,
            'category_id' => $this->category_id,
            'deleted_at' => $this->deleted_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'child_products' => ChildProductResource::collection($this->whenLoaded('childProducts')),
        ];
    }
}
