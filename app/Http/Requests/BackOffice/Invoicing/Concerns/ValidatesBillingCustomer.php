<?php

namespace App\Http\Requests\BackOffice\Invoicing\Concerns;

use App\Domains\Invoicing\Enums\BillingCustomerType;
use App\Domains\Invoicing\Enums\InvoiceDeliveryMethod;
use App\Domains\Invoicing\Services\BillingAddressValidator;
use Closure;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

/**
 * Rules shared by the creation and the update of a billing customer. The lengths follow the Swiss
 * QR-bill, so that every saved customer can be invoiced.
 */
trait ValidatesBillingCustomer
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('country'))) {
            $this->merge(['country' => mb_strtoupper(trim($this->input('country')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(BillingCustomerType::class)],
            'first_name' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn (): bool => $this->input('type') === BillingCustomerType::Individual->value),
            ],
            'last_name' => [
                'nullable',
                'string',
                'max:255',
                $this->fullNameFits(...),
                Rule::requiredIf(fn (): bool => $this->input('type') === BillingCustomerType::Individual->value),
            ],
            'organization_name' => [
                'nullable',
                'string',
                'max:'.BillingAddressValidator::NAME_MAX_LENGTH,
                Rule::requiredIf(fn (): bool => $this->input('type') === BillingCustomerType::Organization->value),
            ],
            'address' => ['required', 'string', 'max:'.BillingAddressValidator::ADDRESS_MAX_LENGTH],
            'postal_code' => ['required', 'string', 'max:'.BillingAddressValidator::POSTAL_CODE_MAX_LENGTH],
            'city' => ['required', 'string', 'max:'.BillingAddressValidator::CITY_MAX_LENGTH],
            'country' => ['required', 'string', 'size:2', Rule::in(Countries::getCountryCodes())],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::requiredIf(fn (): bool => $this->input('preferred_invoice_delivery') === InvoiceDeliveryMethod::Email->value),
            ],
            'phone' => ['nullable', 'string', 'max:50'],
            'preferred_invoice_delivery' => ['required', Rule::enum(InvoiceDeliveryMethod::class)],
            'sync_with_member' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Le type de client est obligatoire.',
            'type.enum' => 'Le type de client est invalide.',
            'first_name.required' => 'Le prénom est obligatoire pour un particulier.',
            'last_name.required' => 'Le nom est obligatoire pour un particulier.',
            'organization_name.required' => "Le nom de l'organisation est obligatoire.",
            'organization_name.max' => "Le nom de l'organisation ne peut pas dépasser :max caractères.",
            'address.required' => "L'adresse est obligatoire.",
            'address.max' => "L'adresse ne peut pas dépasser :max caractères.",
            'postal_code.required' => 'Le code postal est obligatoire.',
            'postal_code.max' => 'Le code postal ne peut pas dépasser :max caractères.',
            'city.required' => 'La ville est obligatoire.',
            'city.max' => 'La ville ne peut pas dépasser :max caractères.',
            'country.required' => 'Le pays est obligatoire.',
            'country.size' => 'Le pays doit être un code à deux lettres.',
            'country.in' => "Ce code pays n'existe pas.",
            'email.required' => "L'email est obligatoire pour l'envoi par email.",
            'email.email' => "L'email n'est pas valide.",
            'preferred_invoice_delivery.required' => "Le mode d'envoi est obligatoire.",
        ];
    }

    private function fullNameFits(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->input('type') !== BillingCustomerType::Individual->value) {
            return;
        }

        $fullName = trim($this->string('first_name').' '.$this->string('last_name'));

        if (mb_strlen($fullName) > BillingAddressValidator::NAME_MAX_LENGTH) {
            $fail('Le prénom et le nom ne peuvent pas dépasser '.BillingAddressValidator::NAME_MAX_LENGTH.' caractères au total.');
        }
    }
}
