<?php

namespace App\Http\Requests\API\Stock;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockLossRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('record stock loss');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'operating_day_id' => [
                'required',
                'integer',
                'exists:operating_days,id',
            ],
            'stock_location_id' => [
                'required',
                'integer',
                Rule::exists('stock_locations', 'id')->where('active', true),
            ],
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('is_stockable', true)->withoutTrashed(),
            ],
            'quantity' => [
                'required',
                'integer',
                'min:1',
            ],
            'reason' => [
                'required',
                'string',
                'max:1000',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'stock_location_id.exists' => 'Cet emplacement n\'existe pas ou est désactivé.',
            'product_id.exists' => 'Ce produit n\'existe pas ou n\'est pas suivi en stock.',
        ];
    }
}
