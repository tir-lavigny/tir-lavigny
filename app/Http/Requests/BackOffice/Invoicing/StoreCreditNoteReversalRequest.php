<?php

namespace App\Http\Requests\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\CreditNote;
use App\Domains\Invoicing\Rules\WithinIssueDateWindow;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCreditNoteReversalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reverse', $this->route('creditNote')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var CreditNote $creditNote */
        $creditNote = $this->route('creditNote');

        return [
            'reason' => ['required', 'string', 'max:1000'],
            'issue_date' => ['nullable', 'date', new WithinIssueDateWindow],
            'items' => ['required', 'array', 'min:1'],
            'items.*.credit_note_item_id' => [
                'nullable',
                'integer',
                Rule::exists('credit_note_items', 'id')->where('credit_note_id', $creditNote->id),
            ],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.amount' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.credit_note_item_id.exists' => 'La ligne d’origine n’appartient pas à l’avoir annulé.',
        ];
    }
}
