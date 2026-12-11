<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;

/**
 * Validation shared by every document with item lines: invoices, bills, estimates and credit notes.
 */
trait ValidatesLineItems
{
    /** Drop blank rows (no name, no item) and clear the tax rate of non-taxable rows. */
    protected function prepareLines(): void
    {
        $lines = collect($this->input('lines', []))
            ->filter(fn ($l) => is_array($l) && (filled($l['name'] ?? null) || filled($l['item_id'] ?? null)))
            ->map(fn ($l) => array_merge($l, [
                'hsn_sac' => filled($l['hsn_sac'] ?? null) ? preg_replace('/\s+/', '', (string) $l['hsn_sac']) : null,
                'discount_percent' => filled($l['discount_percent'] ?? null) ? $l['discount_percent'] : 0,
                'tax_rate_id' => ($l['tax_preference'] ?? null) === 'taxable' ? ($l['tax_rate_id'] ?? null) : null,
            ]))
            ->values()
            ->all();

        $this->merge(['lines' => $lines]);
    }

    protected function lineRules(int $companyId): array
    {
        return [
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

    protected function lineMessages(): array
    {
        return [
            'lines.required' => 'Add at least one item.',
            'lines.min' => 'Add at least one item.',
            'lines.*.name.required' => 'Enter an item name.',
            'lines.*.hsn_sac.regex' => 'HSN/SAC must be 4 to 8 digits.',
            'lines.*.quantity.gt' => 'Quantity must be more than 0.',
            'lines.*.tax_rate_id.required_if' => 'Choose a tax rate.',
        ];
    }

    public function lines(): array
    {
        return $this->validated('lines');
    }
}
