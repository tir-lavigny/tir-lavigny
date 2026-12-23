<?php

namespace App\Http\Requests\BackOffice\MembershipFees;

use App\Domains\MembershipFees\Models\MembershipFeeType;
use App\MemberStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMembershipFeeTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $feeType = $this->route('membershipFeeType');

        return $feeType instanceof MembershipFeeType
            && ($this->user()?->can('update', $feeType) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $feeType = $this->route('membershipFeeType');

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('membership_fee_types', 'name')->ignore($feeType instanceof MembershipFeeType ? $feeType->id : null),
            ],
            'member_status' => [
                'required',
                Rule::enum(MemberStatus::class),
                Rule::when($this->boolean('is_active'), [
                    Rule::unique('membership_fee_types', 'member_status')
                        ->where('is_active', true)
                        ->ignore($feeType instanceof MembershipFeeType ? $feeType->id : null),
                ]),
            ],
            'is_active' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom du type de cotisation est obligatoire.',
            'name.unique' => 'Ce nom de type de cotisation existe déjà.',
            'member_status.required' => 'Le statut de membre est obligatoire.',
            'member_status.enum' => 'Le statut de membre est invalide.',
            'member_status.unique' => 'Un type de cotisation actif existe déjà pour ce statut.',
            'amount.required' => 'Le montant est obligatoire.',
            'amount.numeric' => 'Le montant doit être un nombre.',
            'amount.gt' => 'Le montant doit être supérieur à zéro.',
        ];
    }
}
