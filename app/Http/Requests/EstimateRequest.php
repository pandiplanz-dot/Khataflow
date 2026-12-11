<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesLineItems;
use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EstimateRequest extends FormRequest
{
    use ValidatesLineItems;

    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        $this->prepareLines();
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;
        $contact = Contact::find($this->input('contact_id'));
        $needsPlace = $contact && $contact->gst_treatment !== 'overseas';

        return $this->lineRules($companyId) + [
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')
                ->where('company_id', $companyId)->where('type', Contact::CUSTOMER)->whereNull('deleted_at')],
            'reference' => ['nullable', 'string', 'max:60'],
            'estimate_date' => ['required', 'date'],
            'expiry_date' => ['required', 'date', 'after_or_equal:estimate_date'],
            'place_of_supply_id' => [$needsPlace ? 'required' : 'nullable', 'integer', Rule::exists('states', 'id')],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
            'terms' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return $this->lineMessages() + [
            'expiry_date.after_or_equal' => 'The expiry date cannot be before the estimate date.',
            'place_of_supply_id.required' => 'Choose the place of supply.',
        ];
    }

    public function estimateData(): array
    {
        return $this->safe()->only(['contact_id', 'reference', 'estimate_date', 'expiry_date', 'place_of_supply_id', 'customer_notes', 'terms']);
    }
}
