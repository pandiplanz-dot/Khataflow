<?php

namespace App\Http\Requests;

use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class InvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        // Blank lines (no name, no item) are ignored; non-taxable lines carry no rate.
        $lines = collect($this->input('lines', []))
            ->filter(fn ($l) => is_array($l) && (filled($l['name'] ?? null) || filled($l['item_id'] ?? null)))
            ->map(fn ($l) => array_merge($l, [
                'hsn_sac' => filled($l['hsn_sac'] ?? null) ? preg_replace('/\s+/', '', (string) $l['hsn_sac']) : null,
                'discount_percent' => filled($l['discount_percent'] ?? null) ? $l['discount_percent'] : 0,
                'tax_rate_id' => ($l['tax_preference'] ?? null) === 'taxable' ? ($l['tax_rate_id'] ?? null) : null,
            ]))
            ->values()
            ->all();

        $this->merge([
            'lines' => $lines,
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

        return [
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

            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_id' => ['nullable', 'integer', Rule::exists('items', 'id')->where('company_id', $companyId)],
            'lines.*.name' => ['required', 'string', 'max:150'],
            'lines.*.description' => ['nullable', 'string', 'max:2000'],
            'lines.*.hsn_sac' => ['nullable', 'regex:/^\d{4,8}$/'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999', 'decimal:0,3'],
            'lines.*.rate' => ['required', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'],
            'lines.*.discount_percent' => ['numeric', 'between:0,100', 'decimal:0,2'],
            'lines.*.tax_preference' => ['required', Rule::in(array_keys(config('khataflow.tax_preferences')))],
            'lines.*.tax_rate_id' => ['nullable', 'required_if:lines.*.tax_preference,taxable', 'integer',
                Rule::exists('tax_rates', 'id')->where('company_id', $companyId)],
        ];
    }

    public function messages(): array
    {
        return [
            'invoice_number.unique' => 'Another invoice already has this number.',
            'invoice_number.required' => 'Enter an invoice number.',
            'due_date.after_or_equal' => 'The due date cannot be before the invoice date.',
            'place_of_supply_id.required' => 'Choose the place of supply.',
            'lines.required' => 'Add at least one item.',
            'lines.min' => 'Add at least one item.',
            'lines.*.name.required' => 'Enter an item name.',
            'lines.*.hsn_sac.regex' => 'HSN/SAC must be 4 to 8 digits.',
            'lines.*.quantity.gt' => 'Quantity must be more than 0.',
            'lines.*.tax_rate_id.required_if' => 'Choose a tax rate.',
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

    public function lines(): array
    {
        return $this->validated('lines');
    }
}
