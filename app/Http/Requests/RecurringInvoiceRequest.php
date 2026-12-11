<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesLineItems;
use App\Models\Contact;
use App\Models\RecurringInvoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecurringInvoiceRequest extends FormRequest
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
            'profile_name' => trim((string) $this->input('profile_name')),
            'end_date' => $this->input('end_date') ?: null,
        ]);
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;
        $profile = $this->route('recurring_invoice');
        $contact = Contact::find($this->input('contact_id'));
        $needsPlace = $contact && $contact->gst_treatment !== 'overseas';

        return $this->lineRules($companyId) + [
            'profile_name' => ['required', 'string', 'max:100', Rule::unique('recurring_invoices')->where('company_id', $companyId)->ignore($profile?->id)],
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')
                ->where('company_id', $companyId)->where('type', Contact::CUSTOMER)->whereNull('deleted_at')],
            'repeat_every' => ['required', 'integer', 'between:1,99'],
            'repeat_unit' => ['required', Rule::in(array_keys(RecurringInvoice::UNITS))],
            // A new profile cannot start in the past, or it would create a burst of back-dated invoices.
            'start_date' => ['required', 'date', ...($profile ? [] : ['after_or_equal:today'])],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'after_create' => ['required', Rule::in(array_keys(RecurringInvoice::AFTER_CREATE))],
            'payment_term_id' => ['nullable', 'integer', Rule::exists('payment_terms', 'id')->where('company_id', $companyId)],
            'place_of_supply_id' => [$needsPlace ? 'required' : 'nullable', 'integer', Rule::exists('states', 'id')],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return $this->lineMessages() + [
            'profile_name.unique' => 'Another recurring profile already has this name.',
            'start_date.after_or_equal' => 'The first invoice date cannot be in the past.',
            'end_date.after_or_equal' => 'The end date must be on or after the start date.',
            'place_of_supply_id.required' => 'Choose the place of supply.',
        ];
    }

    public function profileData(): array
    {
        return $this->safe()->only([
            'profile_name', 'contact_id', 'repeat_every', 'repeat_unit', 'start_date', 'end_date', 'after_create',
            'payment_term_id', 'place_of_supply_id', 'customer_notes', 'terms',
        ]);
    }
}
