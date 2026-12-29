<?php

namespace App\Http\Requests\BackOffice\Invoicing;

use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Enums\InvoiceType;
use App\Domains\Invoicing\Models\BillingCustomer;
use App\Domains\Invoicing\Models\Invoice;
use App\Domains\Invoicing\Rules\WithinIssueDateWindow;
use App\Http\Requests\BackOffice\Invoicing\Concerns\ValidatesInvoiceLines;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreInvoiceRequest extends FormRequest
{
    use ValidatesInvoiceLines;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Invoice::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'billing_customer_ids' => ['required_without:member_ids', 'array', 'max:100'],
            'billing_customer_ids.*' => ['required', 'integer', 'distinct', Rule::exists('billing_customers', 'id')->whereNull('closed_at')],
            'member_ids' => ['array', 'max:100', Rule::prohibitedIf(! $this->user()->can('create', BillingCustomer::class))],
            'member_ids.*' => ['required', 'integer', 'distinct', Rule::exists('members', 'id')->whereNull('anonymized_at')],
            'type' => ['sometimes', 'required', Rule::enum(InvoiceType::class)],
            'subject' => ['nullable', 'string', 'max:60'],
            'delivery_method' => ['present', 'nullable', Rule::enum(InvoiceDeliveryMethod::class)],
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
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'billing_customer_ids.required_without' => 'Sélectionnez au moins un client à facturer.',
            'billing_customer_ids.max' => 'Vous ne pouvez pas facturer plus de 100 clients à la fois.',
            'billing_customer_ids.*.exists' => 'Un des clients sélectionnés est introuvable ou clôturé.',
            'member_ids.max' => 'Vous ne pouvez pas facturer plus de 100 membres à la fois.',
            'member_ids.prohibited' => 'Vous ne pouvez pas créer de client de facturation pour un membre.',
            'member_ids.*.exists' => 'Un des membres sélectionnés est introuvable ou anonymisé.',
            'due_date.required' => "L'échéance est obligatoire.",
            'due_date.after_or_equal' => "L'échéance ne peut pas être antérieure à la date d'émission.",
            'items.required' => 'La facture doit contenir au moins une ligne.',
        ];
    }
}
