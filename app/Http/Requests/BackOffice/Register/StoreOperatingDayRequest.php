<?php

namespace App\Http\Requests\BackOffice\Register;

use App\Domains\Register\Rules\DateNotDuplicate;
use App\Domains\Register\Rules\NoOpenDayExists;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperatingDayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('open day');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'season_id' => [
                'required',
                'exists:seasons,id,deleted_at,NULL',
                new NoOpenDayExists,
            ],
            'date' => [
                'bail',
                'required',
                'date',
                Rule::date()->beforeOrEqual(Carbon::today('Europe/Zurich')),
                new DateNotDuplicate,
            ],
        ];
    }
}
