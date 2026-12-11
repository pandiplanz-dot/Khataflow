<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Services\Attachments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount_includes_tax' => $this->boolean('amount_includes_tax'),
            'hsn_sac' => filled($this->input('hsn_sac')) ? preg_replace('/\s+/', '', (string) $this->input('hsn_sac')) : null,
        ]);
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;

        return [
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')->where('company_id', $companyId)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999.99', 'decimal:0,2'],
            'tax_rate_id' => ['nullable', 'integer', Rule::exists('tax_rates', 'id')->where('company_id', $companyId)],
            'amount_includes_tax' => ['boolean'],
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')
                ->where('company_id', $companyId)->where('type', Contact::VENDOR)->whereNull('deleted_at')],
            'payment_mode_id' => ['nullable', 'integer', Rule::exists('payment_modes', 'id')->where('company_id', $companyId)],
            'reference' => ['nullable', 'string', 'max:100'],
            'hsn_sac' => ['nullable', 'regex:/^\d{4,8}$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'receipt' => Attachments::rules(),
            'remove_receipt' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'expense_date.before_or_equal' => 'The expense date cannot be in the future.',
            'expense_category_id.required' => 'Choose a category.',
            'amount.gt' => 'Enter an amount more than 0.',
            'hsn_sac.regex' => 'HSN/SAC must be 4 to 8 digits.',
            'receipt.mimes' => 'Attach a PDF or an image (JPG, PNG, WebP).',
            'receipt.max' => 'The receipt must be 5 MB or smaller.',
        ];
    }
}
