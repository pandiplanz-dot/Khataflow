<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Models\State;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware checks permissions.
    }

    /** customer or vendor, taken from the route name (customers.store, vendors.update, ...). */
    public function contactType(): string
    {
        return str_starts_with((string) $this->route()?->getName(), 'vendors.') ? Contact::VENDOR : Contact::CUSTOMER;
    }

    protected function prepareForValidation(): void
    {
        $merge = [
            'gstin' => $this->filled('gstin') ? strtoupper(trim($this->input('gstin'))) : null,
            'pan' => $this->filled('pan') ? strtoupper(trim($this->input('pan'))) : null,
        ];

        $treatment = config('khataflow.gst_treatments.'.$this->input('gst_treatment'));

        // A GSTIN and Indian place of supply only make sense for some treatments: drop them otherwise.
        if ($treatment && ! $treatment['gstin']) {
            $merge['gstin'] = null;
        }
        if ($treatment && ! $treatment['place_of_supply']) {
            $merge['place_of_supply_id'] = null;
        }

        if ($this->boolean('shipping_same_as_billing')) {
            foreach (['address_line1', 'address_line2', 'city', 'state_id', 'pincode', 'country'] as $field) {
                $merge["shipping_{$field}"] = $this->input("billing_{$field}");
            }
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $treatments = config('khataflow.gst_treatments');
        $treatment = $treatments[$this->input('gst_treatment')] ?? null;
        $state = Rule::exists('states', 'id')->where('is_active', true);

        $rules = [
            'contact_type' => ['required', Rule::in(['business', 'individual'])],
            'display_name' => ['required', 'string', 'max:150'],
            'company_name' => ['nullable', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{6,20}$/'],

            'gst_treatment' => ['required', Rule::in(array_keys($treatments))],
            'gstin' => [
                Rule::requiredIf((bool) ($treatment['gstin'] ?? false)), 'nullable', 'string', 'size:15', 'regex:'.CompanyRequest::GSTIN_REGEX,
                Rule::unique('contacts', 'gstin')
                    ->where('company_id', $this->user()->current_company_id)
                    ->where('type', $this->contactType())
                    ->whereNull('deleted_at')
                    ->ignore($this->route('contact')?->id),
            ],
            'pan' => ['nullable', 'string', 'size:10', 'regex:'.CompanyRequest::PAN_REGEX],
            'place_of_supply_id' => [Rule::requiredIf((bool) ($treatment['place_of_supply'] ?? true)), 'nullable', 'integer', $state],

            'payment_term_id' => ['nullable', 'integer', Rule::exists('payment_terms', 'id')->where('company_id', $this->user()->current_company_id)],
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'shipping_same_as_billing' => ['sometimes', 'boolean'],
        ];

        foreach (['billing', 'shipping'] as $prefix) {
            $india = $this->input("{$prefix}_country", 'India') === 'India';
            $rules += [
                "{$prefix}_address_line1" => ['nullable', 'string', 'max:255'],
                "{$prefix}_address_line2" => ['nullable', 'string', 'max:255'],
                "{$prefix}_city" => ['nullable', 'string', 'max:100'],
                "{$prefix}_state_id" => ['nullable', 'integer', $state],
                "{$prefix}_pincode" => ['nullable', 'string', $india ? 'regex:/^[1-9][0-9]{5}$/' : 'max:10'],
                "{$prefix}_country" => ['nullable', 'string', 'max:60'],
            ];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'gstin.regex' => 'Enter a valid 15-character GSTIN, e.g. 29ABCDE1234F1Z5.',
            'gstin.required' => 'A GSTIN is required for this GST treatment.',
            'gstin.unique' => 'Another '.$this->contactType().' already has this GSTIN.',
            'pan.regex' => 'Enter a valid PAN, e.g. ABCDE1234F.',
            'place_of_supply_id.required' => 'Choose the place of supply.',
            'billing_pincode.regex' => 'Enter a valid 6-digit pincode.',
            'shipping_pincode.regex' => 'Enter a valid 6-digit pincode.',
            'phone.regex' => 'Enter a valid phone number.',
        ];
    }

    public function attributes(): array
    {
        return [
            'gstin' => 'GSTIN',
            'pan' => 'PAN',
            'place_of_supply_id' => 'place of supply',
            'payment_term_id' => 'payment term',
            'billing_state_id' => 'billing state',
            'shipping_state_id' => 'shipping state',
        ];
    }

    /** GSTIN cross-checks: first 2 digits = place of supply state, characters 3-12 = PAN. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->gstin || $validator->errors()->hasAny(['gstin', 'pan', 'place_of_supply_id'])) {
                    return;
                }

                // SEZ units may sit in any state, but their GSTIN still carries their own state code.
                $state = State::find($this->place_of_supply_id);
                if ($state && $this->gst_treatment !== 'sez' && substr($this->gstin, 0, 2) !== $state->gst_code) {
                    $validator->errors()->add('gstin', 'GSTIN starts with '.substr($this->gstin, 0, 2).", but the place of supply is {$state->name} ({$state->gst_code}).");
                }

                if ($this->pan && substr($this->gstin, 2, 10) !== $this->pan) {
                    $validator->errors()->add('pan', 'PAN does not match the PAN inside the GSTIN.');
                }
            },
        ];
    }

    public function contactData(): array
    {
        return collect($this->validated())
            ->except(['shipping_same_as_billing'])
            ->merge(['opening_balance' => $this->validated('opening_balance') ?? 0])
            ->all();
    }
}
