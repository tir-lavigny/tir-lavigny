<?php

namespace App\Http\Requests\BackOffice\Invoicing;

use App\Http\Requests\BackOffice\Invoicing\Concerns\ValidatesBillingCustomer;
use Illuminate\Foundation\Http\FormRequest;

class UpdateBillingCustomerRequest extends FormRequest
{
    use ValidatesBillingCustomer;

    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('billingCustomer')) ?? false;
    }
}
