<?php

namespace App\Http\Requests;

use App\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ItemRequest extends FormRequest
{
    // HSN for goods: 4, 6 or 8 digits. SAC for services: 6 digits starting with 99.
    public const HSN_REGEX = '/^\d{4}(\d{2}){0,2}$/';

    public const SAC_REGEX = '/^99\d{4}$/';

    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        $taxable = $this->input('tax_preference') === 'taxable';

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'sku' => $this->filled('sku') ? trim((string) $this->input('sku')) : null,
            'hsn_sac' => $this->filled('hsn_sac') ? preg_replace('/\s+/', '', (string) $this->input('hsn_sac')) : null,
            // Only taxable items carry a rate; a sales/purchase price only when the item is sold/bought.
            'tax_rate_id' => $taxable ? $this->input('tax_rate_id') : null,
            'is_sellable' => $this->boolean('is_sellable'),
            'is_purchasable' => $this->boolean('is_purchasable'),
        ]);

        if (! $this->boolean('is_sellable')) {
            $this->merge(['selling_price' => null, 'sales_description' => null]);
        }
        if (! $this->boolean('is_purchasable')) {
            $this->merge(['purchase_price' => null, 'purchase_description' => null]);
        }
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;
        $item = $this->route('item');
        $unique = fn (string $column) => Rule::unique('items', $column)
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->ignore($item?->id);
        $money = ['numeric', 'min:0', 'max:9999999999999.99', 'decimal:0,2'];

        return [
            'type' => ['required', Rule::in(array_keys(config('khataflow.item_types')))],
            'name' => ['required', 'string', 'max:150', $unique('name')],
            'sku' => ['nullable', 'string', 'max:50', $unique('sku')],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $companyId)],
            'hsn_sac' => ['nullable', 'string', $this->input('type') === Item::SERVICE ? 'regex:'.self::SAC_REGEX : 'regex:'.self::HSN_REGEX],
            'tax_preference' => ['required', Rule::in(array_keys(config('khataflow.tax_preferences')))],
            'tax_rate_id' => ['nullable', 'required_if:tax_preference,taxable', 'integer', Rule::exists('tax_rates', 'id')->where('company_id', $companyId)],
            'is_sellable' => ['boolean'],
            'selling_price' => ['nullable', 'required_if:is_sellable,true', ...$money],
            'sales_description' => ['nullable', 'string', 'max:2000'],
            'is_purchasable' => ['boolean'],
            'purchase_price' => ['nullable', 'required_if:is_purchasable,true', ...$money],
            'purchase_description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'An item with this name already exists.',
            'sku.unique' => 'Another item already uses this SKU.',
            'hsn_sac.regex' => $this->input('type') === Item::SERVICE
                ? 'SAC code must be 6 digits starting with 99 (e.g. 998314).'
                : 'HSN code must be 4, 6 or 8 digits (e.g. 8471).',
            'tax_rate_id.required_if' => 'Choose a tax rate for a taxable item.',
            'selling_price.required_if' => 'Enter a selling price, or untick "Sell this item".',
            'purchase_price.required_if' => 'Enter a cost price, or untick "Buy this item".',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! $this->boolean('is_sellable') && ! $this->boolean('is_purchasable')) {
                    $validator->errors()->add('is_sellable', 'An item must be sold, bought, or both.');
                }
            },
        ];
    }

    public function itemData(): array
    {
        return $this->safe()->only([
            'type', 'name', 'sku', 'unit_id', 'hsn_sac', 'tax_preference', 'tax_rate_id',
            'is_sellable', 'selling_price', 'sales_description',
            'is_purchasable', 'purchase_price', 'purchase_description',
        ]);
    }
}
