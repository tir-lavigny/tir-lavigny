<?php

namespace App\Http\Requests\BackOffice\Stock;

use App\Domains\Stock\Models\StockLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage stock');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var StockLocation $fromLocation */
        $fromLocation = $this->route('fromLocation');

        return [
            'to_location_id' => [
                'required',
                'integer',
                Rule::exists('stock_locations', 'id')->where('active', true),
                Rule::notIn([$fromLocation->id]),
            ],
            'items' => [
                'required',
                'array',
                'min:1',
            ],
            'items.*.product_id' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('products', 'id')->where('is_stockable', true)->withoutTrashed(),
            ],
            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
            ],
            'reason' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'to_location_id.exists' => 'Cet emplacement n\'existe pas ou est désactivé.',
            'to_location_id.not_in' => 'Choisissez un autre emplacement que celui de départ.',
            'items.*.product_id.exists' => 'Ce produit n\'existe pas ou n\'est pas suivi en stock.',
        ];
    }
}
