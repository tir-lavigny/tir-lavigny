<?php

namespace App\Http\Requests\BackOffice\Stock;

use App\Domains\Stock\Enums\StockCountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockCountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manage stock');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'stock_location_id' => [
                'required',
                'integer',
                Rule::exists('stock_locations', 'id')->where('active', true),
            ],
            'type' => [
                'required',
                Rule::enum(StockCountType::class),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'stock_location_id.exists' => 'Cet emplacement n\'existe pas ou est désactivé.',
        ];
    }
}
