<?php

namespace App\Http\Requests\BackOffice\Invoicing;

use Illuminate\Foundation\Http\FormRequest;

class IssueInvoicesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->canAny(['issue invoices', 'manage invoicing']) ?? false;
    }

    /**
     * The PDF of each invoice is generated during the request, which limits their number.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'invoice_ids' => ['required', 'array', 'max:50'],
            'invoice_ids.*' => ['required', 'integer', 'distinct', 'exists:invoices,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'invoice_ids.required' => 'Sélectionnez au moins un brouillon.',
            'invoice_ids.array' => 'La sélection de factures est invalide.',
            'invoice_ids.max' => 'Vous ne pouvez pas émettre plus de 50 factures à la fois.',
            'invoice_ids.*.exists' => 'Une des factures sélectionnées est introuvable.',
        ];
    }
}
