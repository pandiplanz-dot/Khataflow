<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesLineItems;
use App\Models\Contact;
use App\Services\SalesOrderReader;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The checked preview of an Excel sales order: an existing customer or a new one, and the lines.
 */
class SalesOrderImportRequest extends FormRequest
{
    use ValidatesLineItems;

    public function authorize(): bool
    {
        // Route middleware checked estimates.create; adding records needs their own permission.
        return ($this->filled('contact_id') || $this->user()->can('customers.create'))
            && (! $this->boolean('add_items') || $this->user()->can('items.create'));
    }

    protected function prepareForValidation(): void
    {
        $this->prepareLines();
        $this->merge(['new_customer_name' => trim((string) $this->input('new_customer_name')) ?: null]);
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;
        $customers = fn ($query) => $query->where('company_id', $companyId)->where('type', Contact::CUSTOMER)->whereNull('deleted_at');

        return array_merge($this->lineRules($companyId), [
            'lines' => ['required', 'array', 'min:1', 'max:'.SalesOrderReader::MAX_LINES],
            'lines.*.unit' => ['nullable', 'string', 'max:30'],
            // Lines become items, so the HSN code follows the stricter item rule.
            'lines.*.hsn_sac' => ['nullable', 'regex:'.ItemRequest::HSN_REGEX],
            'contact_id' => ['nullable', 'required_without:new_customer_name', 'integer', Rule::exists('contacts', 'id')->where($customers)],
            'new_customer_name' => ['nullable', 'string', 'max:150', Rule::unique('contacts', 'display_name')->where($customers)],
            'reference' => ['nullable', 'string', 'max:60'],
            'estimate_date' => ['required', 'date'],
            'expiry_date' => ['required', 'date', 'after_or_equal:estimate_date'],
            'place_of_supply_id' => ['required', 'integer', Rule::exists('states', 'id')],
            'add_items' => ['boolean'],
        ]);
    }

    public function messages(): array
    {
        return array_merge($this->lineMessages(), [
            'lines.*.hsn_sac.regex' => 'HSN code must be 4, 6 or 8 digits.',
            'contact_id.required_without' => 'Choose a customer, or enter a name for a new one.',
            'new_customer_name.unique' => 'A customer with this name already exists. Choose them from the list.',
            'expiry_date.after_or_equal' => 'The expiry date cannot be before the estimate date.',
            'place_of_supply_id.required' => 'Choose the place of supply.',
        ]);
    }

    public function estimateData(): array
    {
        return $this->safe()->only(['contact_id', 'reference', 'estimate_date', 'expiry_date', 'place_of_supply_id']);
    }

    /** @return array{name: string, place_of_supply_id: int}|null */
    public function newCustomer(): ?array
    {
        return $this->filled('contact_id') ? null : [
            'name' => $this->validated('new_customer_name'),
            'place_of_supply_id' => (int) $this->validated('place_of_supply_id'),
        ];
    }
}
