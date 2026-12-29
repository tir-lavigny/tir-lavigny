<?php

namespace App\Http\Requests\BackOffice\Invoicing;

use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Enums\InvoiceType;
use App\Domains\Invoicing\Rules\WithinIssueDateWindow;
use App\Http\Requests\BackOffice\Invoicing\Concerns\ValidatesInvoiceDelivery;
use App\Http\Requests\BackOffice\Invoicing\Concerns\ValidatesInvoiceLines;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateInvoiceRequest extends FormRequest
{
    use ValidatesInvoiceDelivery;
    use ValidatesInvoiceLines;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('invoice')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'billing_customer_id' => ['required', 'integer', Rule::exists('billing_customers', 'id')->whereNull('closed_at')],
            'type' => ['sometimes', 'required', Rule::enum(InvoiceType::class)],
            'subject' => ['nullable', 'string', 'max:60'],
            'delivery_method' => ['required', Rule::enum(InvoiceDeliveryMethod::class)],
            'issue_date' => ['nullable', 'date', new WithinIssueDateWindow],
            'due_date' => ['required', 'date', Rule::when($this->filled('issue_date'), ['after_or_equal:issue_date'])],
            ...$this->invoiceLineRules(),
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateInvoiceTotals($validator);
                $this->validateInvoiceDelivery($validator);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'billing_customer_id.required' => 'Le client de facturation est obligatoire.',
            'billing_customer_id.exists' => 'Le client de facturation est introuvable ou clôturé.',
            'due_date.required' => "L'échéance est obligatoire.",
            'due_date.after_or_equal' => "L'échéance ne peut pas être antérieure à la date d'émission.",
            'items.required' => 'La facture doit contenir au moins une ligne.',
        ];
    }
}
