<?php

namespace App\Http\Requests;

use App\Models\State;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CompanyRequest extends FormRequest
{
    public const GSTIN_REGEX = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    public const PAN_REGEX = '/^[A-Z]{5}[0-9]{4}[A-Z]$/';

    public function authorize(): bool
    {
        return true; // Route middleware handles access.
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'gstin' => $this->filled('gstin') ? strtoupper(trim($this->input('gstin'))) : null,
            'pan' => $this->filled('pan') ? strtoupper(trim($this->input('pan'))) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:150'],
            'gstin' => ['nullable', 'string', 'size:15', 'regex:'.self::GSTIN_REGEX],
            'pan' => ['nullable', 'string', 'size:10', 'regex:'.self::PAN_REGEX],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            'website' => ['nullable', 'url', 'max:255'],
            'address_line1' => ['required', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state_id' => ['required', 'integer', Rule::exists('states', 'id')->where('is_active', true)],
            'pincode' => ['required', 'regex:/^[1-9][0-9]{5}$/'],
            'currency' => ['required', Rule::in(array_keys(config('khataflow.currencies')))],
            'fy_start_month' => ['required', 'integer', 'between:1,12'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:'.config('khataflow.logo_max_kb')],
            'remove_logo' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'gstin.regex' => 'Enter a valid 15-character GSTIN, e.g. 33ABCDE1234F1Z5.',
            'pan.regex' => 'Enter a valid PAN, e.g. ABCDE1234F.',
            'pincode.regex' => 'Enter a valid 6-digit pincode.',
            'phone.regex' => 'Enter a valid phone number.',
        ];
    }

    public function attributes(): array
    {
        return [
            'gstin' => 'GSTIN',
            'pan' => 'PAN',
            'state_id' => 'state',
            'address_line1' => 'address',
            'fy_start_month' => 'financial year start',
        ];
    }

    /**
     * GSTIN cross-checks: first 2 digits = state GST code, characters 3-12 = PAN.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['gstin', 'pan', 'state_id']) || ! $this->gstin) {
                    return;
                }

                $state = State::find($this->state_id);
                if ($state && substr($this->gstin, 0, 2) !== $state->gst_code) {
                    $validator->errors()->add('gstin', "GSTIN must start with {$state->gst_code}, the GST code for {$state->name}.");
                }

                if ($this->pan && substr($this->gstin, 2, 10) !== $this->pan) {
                    $validator->errors()->add('pan', 'PAN does not match the PAN inside the GSTIN.');
                }
            },
        ];
    }

    /** Validated company fields, without the upload-only keys. */
    public function companyData(): array
    {
        return collect($this->validated())->except(['logo', 'remove_logo'])->all();
    }
}
