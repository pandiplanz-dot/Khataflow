<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesLineItems;
use App\Models\Contact;
use App\Services\Attachments;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BillRequest extends FormRequest
{
    use ValidatesLineItems;

    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        $this->prepareLines();
        $this->merge(['bill_number' => trim((string) $this->input('bill_number'))]);
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;
        $bill = $this->route('bill');
        $vendor = Contact::find($this->input('contact_id'));
        $needsSource = $vendor && $vendor->gst_treatment !== 'overseas';

        return $this->lineRules($companyId) + [
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')
                ->where('company_id', $companyId)->where('type', Contact::VENDOR)->whereNull('deleted_at')],
            // The vendor's own number: unique per vendor, since two vendors may both use "101".
            'bill_number' => ['required', 'string', 'max:40', Rule::unique('bills')
                ->where('company_id', $companyId)->where('contact_id', $this->input('contact_id'))->ignore($bill?->id)],
            'reference' => ['nullable', 'string', 'max:60'],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['required', 'date', 'after_or_equal:bill_date'],
            'payment_term_id' => ['nullable', 'integer', Rule::exists('payment_terms', 'id')->where('company_id', $companyId)],
            'source_of_supply_id' => [$needsSource ? 'required' : 'nullable', 'integer', Rule::exists('states', 'id')],
            'notes' => ['nullable', 'string', 'max:2000'],
            'attachment' => Attachments::rules(),
            'remove_attachment' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return $this->lineMessages() + [
            'bill_number.unique' => 'You have already recorded a bill with this number from this vendor.',
            'bill_number.required' => "Enter the vendor's bill number.",
            'bill_date.before_or_equal' => 'The bill date cannot be in the future.',
            'due_date.after_or_equal' => 'The due date cannot be before the bill date.',
            'source_of_supply_id.required' => 'Choose the state the vendor supplies from.',
            'attachment.mimes' => 'Attach a PDF or an image (JPG, PNG, WebP).',
            'attachment.max' => 'The attachment must be 5 MB or smaller.',
        ];
    }

    public function billData(): array
    {
        return $this->safe()->only([
            'contact_id', 'bill_number', 'reference', 'bill_date', 'due_date', 'payment_term_id', 'source_of_supply_id', 'notes',
        ]);
    }
}
