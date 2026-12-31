<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Organization\CompanySetupController;
use App\Http\Requests\SalesOrderImportRequest;
use App\Models\Contact;
use App\Models\Estimate;
use App\Models\Item;
use App\Models\State;
use App\Models\TaxRate;
use App\Services\SalesOrderImporter;
use App\Services\SalesOrderReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Upload a sales order from Excel, check it on screen, then save it as a draft estimate.
 * The uploaded file itself is only read, never stored.
 */
class SalesOrderImportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:estimates.create')];
    }

    public function create(Request $request): Response
    {
        return $this->page($request, null);
    }

    public function preview(Request $request, SalesOrderReader $reader): Response
    {
        $file = $request->validate(
            ['file' => ['required', 'file', 'max:5120', 'extensions:xlsx,xls']],
            ['file.extensions' => 'Choose an Excel file (.xlsx or .xls).', 'file.max' => 'The file must be smaller than 5 MB.'],
        )['file'];

        $order = $reader->read($file);
        $known = Item::pluck('name')->mapWithKeys(fn ($name) => [mb_strtolower($name) => true]);
        $order['lines'] = array_map(fn (array $line) => $line + SalesOrderImporter::taxFor($line['gst_rate']) + [
            'is_new' => ! $known->has(mb_strtolower($line['name'])),
        ], $order['lines']);

        $company = $request->user()->currentCompany;

        return $this->page($request, [
            'file_name' => $file->getClientOriginalName(),
            'contact_id' => $order['buyer'] ? Contact::ofType(Contact::CUSTOMER)->where('display_name', $order['buyer'])->value('id') : null,
            'place_of_supply_id' => State::where('gst_code', $order['buyer_state_code'])->value('id') ?? $company->state_id,
            'other_company' => $order['seller_gstin'] !== null && $order['seller_gstin'] !== $company->gstin,
            'already_imported' => $order['reference'] ? Estimate::where('reference', $order['reference'])->value('estimate_number') : null,
        ] + $order);
    }

    public function store(SalesOrderImportRequest $request, SalesOrderImporter $importer): RedirectResponse
    {
        $result = $importer->import(
            $request->user()->currentCompany,
            $request->user(),
            $request->estimateData(),
            $request->lines(),
            $request->newCustomer(),
            $request->boolean('add_items'),
        );
        $items = $result['items'];

        return to_route('estimates.show', $result['estimate'])->with('success',
            "Estimate {$result['estimate']->estimate_number} imported as a draft".($items ? ", with {$items} new ".str('item')->plural($items) : '').'.');
    }

    private function page(Request $request, ?array $order): Response
    {
        $company = $request->user()->currentCompany;

        return Inertia::render('estimates/import', [
            'order' => $order,
            'customers' => Contact::ofType(Contact::CUSTOMER)->where('is_active', true)->orderBy('display_name')
                ->get(['id', 'display_name', 'gst_treatment', 'place_of_supply_id']),
            'taxRates' => TaxRate::orderBy('rate')->get(['id', 'name', 'rate']),
            'taxPreferences' => config('khataflow.tax_preferences'),
            'states' => CompanySetupController::stateOptions(),
            'company' => [
                'name' => $company->name,
                'gstin' => $company->gstin,
                'state_id' => $company->state_id,
                'charges_tax' => $company->chargesTax(),
                'round_off' => (bool) $company->round_off_total,
            ],
        ]);
    }
}
