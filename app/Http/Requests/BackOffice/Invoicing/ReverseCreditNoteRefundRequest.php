<?php

namespace App\Http\Requests\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\CreditNoteRefund;
use Illuminate\Foundation\Http\FormRequest;

class ReverseCreditNoteRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        $refund = $this->route('creditNoteRefund');

        return $refund instanceof CreditNoteRefund
            && ($this->user()?->can('refund', $refund->creditNote) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Le motif de l’annulation est obligatoire.',
        ];
    }
}
