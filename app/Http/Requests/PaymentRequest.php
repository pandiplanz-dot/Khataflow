<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesAllocations;
use App\Models\Contact;
use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PaymentRequest extends FormRequest
{
    use ValidatesAllocations;

    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        $this->prepareAllocations();
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;

        return $this->allocationRules('invoice_id') + [
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')
                ->where('company_id', $companyId)->where('type', Contact::CUSTOMER)],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_mode_id' => ['nullable', 'integer', Rule::exists('payment_modes', 'id')->where('company_id', $companyId)],
            'reference' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return $this->allocationMessages('invoice') + [
            'payment_date.before_or_equal' => 'The payment date cannot be in the future.',
        ];
    }

    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->checkAllocations($validator, Invoice::class, 'invoice_id', 'invoice_number', 'invoice', 'customer'),
        ];
    }
}
