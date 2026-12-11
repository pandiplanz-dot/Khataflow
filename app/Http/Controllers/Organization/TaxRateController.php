<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\TaxRate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * GST rates of the current company. Queries are company-scoped by the model.
 */
class TaxRateController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('organization/tax-rates', [
            'rates' => TaxRate::withCount('items')->orderBy('rate')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            $this->keepSingleDefault(TaxRate::create($data));
        });

        return back()->with('success', "Tax rate \"{$data['name']}\" added.");
    }

    public function update(Request $request, TaxRate $taxRate): RedirectResponse
    {
        $data = $this->validated($request, $taxRate);

        DB::transaction(function () use ($taxRate, $data) {
            $taxRate->update($data);
            $this->keepSingleDefault($taxRate);
        });

        return back()->with('success', "Tax rate \"{$taxRate->name}\" updated.");
    }

    public function destroy(TaxRate $taxRate): RedirectResponse
    {
        if ($taxRate->items()->exists()) {
            return back()->with('error', "\"{$taxRate->name}\" is used by items. Change their tax rate first.");
        }
        if (\DB::table('recurring_invoice_items')->where('tax_rate_id', $taxRate->id)->exists()) {
            return back()->with('error', "\"{$taxRate->name}\" is used by recurring invoice profiles. Edit those first.");
        }

        $taxRate->delete();

        return back()->with('success', "Tax rate \"{$taxRate->name}\" deleted.");
    }

    private function validated(Request $request, ?TaxRate $rate = null): array
    {
        $companyId = $request->user()->current_company_id;
        $unique = fn (string $column) => Rule::unique('tax_rates', $column)->where('company_id', $companyId)->ignore($rate?->id);

        return $request->validate([
            'name' => ['required', 'string', 'max:50', $unique('name')],
            'rate' => ['required', 'numeric', 'between:0,100', 'decimal:0,2', $unique('rate')],
            'is_default' => ['boolean'],
        ], [
            'name.unique' => 'A tax rate with this name already exists.',
            'rate.unique' => 'A tax rate with this percentage already exists.',
        ]);
    }

    /** Only one rate per company can be the default for new items. */
    private function keepSingleDefault(TaxRate $rate): void
    {
        if ($rate->is_default) {
            TaxRate::whereKeyNot($rate->id)->where('is_default', true)->update(['is_default' => false]);
        }
    }
}
