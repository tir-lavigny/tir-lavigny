<?php

namespace App\Http\Requests\BackOffice\Invoicing;

use App\Domains\Invoicing\Models\BillingCustomer;
use App\Http\Requests\BackOffice\Invoicing\Concerns\ValidatesBillingCustomer;
use Illuminate\Foundation\Http\FormRequest;

class StoreBillingCustomerRequest extends FormRequest
{
    use ValidatesBillingCustomer;

    public function authorize(): bool
    {
        return $this->user()?->can('create', BillingCustomer::class) ?? false;
    }
}
