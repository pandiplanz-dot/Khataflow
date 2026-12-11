<?php

namespace App\Http\Controllers\Sales\Concerns;

use App\Http\Controllers\Organization\CompanySetupController;
use App\Models\Contact;
use App\Models\Item;
use App\Models\PaymentTerm;
use App\Models\TaxRate;

/**
 * The lists an invoice, estimate or credit note form needs: customers, sellable items,
 * tax rates, terms, states and the company's tax settings.
 */
trait SalesFormOptions
{
    /** @param  int|null  $keepCustomerId  an inactive customer that the document already uses stays selectable */
    protected function salesFormOptions(?int $keepCustomerId = null): array
    {
        $company = auth()->user()->currentCompany;

        $customers = Contact::ofType(Contact::CUSTOMER)
            ->where(fn ($q) => $q->where('is_active', true)->when($keepCustomerId, fn ($q) => $q->orWhere('id', $keepCustomerId)))
            ->orderBy('display_name')
            ->get(['id', 'display_name', 'company_name', 'gstin', 'gst_treatment', 'place_of_supply_id', 'payment_term_id', 'email']);

        $items = Item::with('unit:id,name')
            ->where('is_active', true)
            ->where('is_sellable', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Item $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'description' => $i->sales_description,
                'hsn_sac' => $i->hsn_sac,
                'unit' => $i->unit?->name,
                'rate' => $i->selling_price,
                'tax_preference' => $i->tax_preference,
                'tax_rate_id' => $i->tax_rate_id,
            ]);

        return [
            'customers' => $customers,
            'items' => $items,
            'taxRates' => TaxRate::orderBy('rate')->get(['id', 'name', 'rate']),
            'defaultTaxRateId' => TaxRate::where('is_default', true)->value('id'),
            'paymentTerms' => PaymentTerm::orderBy('days')->get(['id', 'name', 'days']),
            'states' => CompanySetupController::stateOptions(),
            'taxPreferences' => config('khataflow.tax_preferences'),
            'settings' => [
                'state_id' => $company->state_id,
                'charges_tax' => $company->chargesTax(),
                'round_off' => (bool) $company->round_off_total,
                'terms' => $company->invoice_terms,
                'notes' => $company->invoice_notes,
            ],
        ];
    }
}
