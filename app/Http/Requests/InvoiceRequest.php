<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesLineItems;
use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class InvoiceRequest extends FormRequest
{
    use ValidatesLineItems;

    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        $this->prepareLines();

        $this->merge([
            'invoice_number' => trim((string) $this->input('invoice_number')),
            'auto_number' => $this->boolean('auto_number'),
        ]);
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;
        $invoice = $this->route('invoice');
        $contact = Contact::find($this->input('contact_id'));
        $needsPlace = $contact && $contact->gst_treatment !== 'overseas';

        return $this->lineRules($companyId) + [
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')
                ->where('company_id', $companyId)->where('type', Contact::CUSTOMER)->whereNull('deleted_at')],
            'auto_number' => ['boolean'],
            'invoice_number' => [
                Rule::requiredIf(! $this->boolean('auto_number')), 'nullable', 'string', 'max:40',
                Rule::unique('invoices')->where('company_id', $companyId)->ignore($invoice?->id),
            ],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:invoice_date'],
            'payment_term_id' => ['nullable', 'integer', Rule::exists('payment_terms', 'id')->where('company_id', $companyId)],
            'place_of_supply_id' => [$needsPlace ? 'required' : 'nullable', 'integer', Rule::exists('states', 'id')],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return $this->lineMessages() + [
            'invoice_number.unique' => 'Another invoice already has this number.',
            'invoice_number.required' => 'Enter an invoice number.',
            'due_date.after_or_equal' => 'The due date cannot be before the invoice date.',
            'place_of_supply_id.required' => 'Choose the place of supply.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $invoice = $this->route('invoice');
                if ($invoice && $invoice->contact_id !== (int) $this->input('contact_id') && $invoice->status !== 'draft') {
                    $validator->errors()->add('contact_id', 'The customer of a sent invoice cannot be changed.');
                }
            },
        ];
    }

    public function invoiceData(): array
    {
        return $this->safe()->only([
            'contact_id', 'invoice_number', 'invoice_date', 'due_date', 'payment_term_id',
            'place_of_supply_id', 'customer_notes', 'terms',
        ]);
    }
}
