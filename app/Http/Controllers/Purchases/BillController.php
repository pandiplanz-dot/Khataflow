<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Organization\CompanySetupController;
use App\Http\Requests\BillRequest;
use App\Models\Bill;
use App\Models\Contact;
use App\Models\Item;
use App\Models\PaymentTerm;
use App\Models\TaxRate;
use App\Services\Attachments;
use App\Services\BillService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Vendor bills: what the company owes. Company-scoped by the model, so another company's bill is a 404.
 */
class BillController extends Controller implements HasMiddleware
{
    public function __construct(private BillService $bills, private Attachments $attachments) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:bills.view', only: ['index', 'show', 'attachment']),
            new Middleware('permission:bills.create', only: ['create', 'store']),
            new Middleware('permission:bills.edit', only: ['edit', 'update']),
            new Middleware('permission:bills.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $statuses = ['all', 'unpaid', 'overdue', 'paid'];
        $status = in_array($request->query('status'), $statuses, true) ? $request->query('status') : 'all';

        $bills = Bill::query()
            ->when($status === 'unpaid', fn ($q) => $q->unpaid())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'paid', fn ($q) => $q->where('status', Bill::PAID))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('bill_number', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhere('vendor_name', 'like', "%{$search}%")))
            ->orderByDesc('bill_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Bill $b) => $b->only(['id', 'bill_number', 'reference', 'bill_date', 'due_date', 'vendor_name', 'total', 'balance_due', 'display_status']));

        return Inertia::render('bills/index', [
            'bills' => $bills,
            'filters' => ['search' => $search, 'status' => $status],
            'summary' => [
                'outstanding' => Bill::unpaid()->sum('balance_due'),
                'overdue' => Bill::overdue()->sum('balance_due'),
                'dueThisWeek' => Bill::unpaid()->whereBetween('due_date', [today(), today()->addDays(7)])->sum('balance_due'),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, ['preselectedVendorId' => $request->integer('vendor') ?: null]);
    }

    public function store(BillRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->billData();
        if ($request->hasFile('attachment')) {
            $file = $this->attachments->store($request->file('attachment'), $user->current_company_id, 'bills');
            $data += ['attachment_path' => $file['path'], 'attachment_name' => $file['name']];
        }

        $bill = $this->bills->create($user->currentCompany, $user, $data, $request->lines());

        return to_route('bills.show', $bill)->with('success', "Bill {$bill->bill_number} from {$bill->vendor_name} recorded.");
    }

    public function show(Bill $bill): Response
    {
        $bill->load(['items', 'sourceOfSupply:id,name,gst_code', 'allocations.payment.mode']);

        return Inertia::render('bills/show', [
            'bill' => $bill->toArray() + ['has_attachment' => (bool) $bill->attachment_path],
            'payments' => $bill->allocations->map(fn ($a) => [
                'id' => $a->payment->id,
                'payment_number' => $a->payment->payment_number,
                'payment_date' => $a->payment->payment_date->format('Y-m-d'),
                'mode' => $a->payment->mode?->name,
                'reference' => $a->payment->reference,
                'amount' => $a->amount,
            ]),
            'canEdit' => $bill->isEditable(),
        ]);
    }

    public function edit(Bill $bill): Response|RedirectResponse
    {
        if (! $bill->isEditable()) {
            return to_route('bills.show', $bill)->with('error', 'A bill with payments cannot be edited. Delete its payments first.');
        }

        return $this->form($bill->load('items'), []);
    }

    public function update(BillRequest $request, Bill $bill): RedirectResponse
    {
        if (! $bill->isEditable()) {
            return to_route('bills.show', $bill)->with('error', 'A bill with payments cannot be edited. Delete its payments first.');
        }

        $data = $request->billData();
        if ($request->hasFile('attachment') || $request->boolean('remove_attachment')) {
            $this->attachments->delete($bill->attachment_path);
            $data += ['attachment_path' => null, 'attachment_name' => null];
        }
        if ($request->hasFile('attachment')) {
            $file = $this->attachments->store($request->file('attachment'), $request->user()->current_company_id, 'bills');
            $data = array_merge($data, ['attachment_path' => $file['path'], 'attachment_name' => $file['name']]);
        }

        $this->bills->update($bill, $request->user()->currentCompany, $data, $request->lines());

        return to_route('bills.show', $bill)->with('success', "Bill {$bill->bill_number} updated.");
    }

    public function destroy(Bill $bill): RedirectResponse
    {
        if ($bill->allocations()->exists()) {
            return back()->with('error', 'This bill has payments. Delete those payments before deleting the bill.');
        }

        $this->attachments->delete($bill->attachment_path);
        $bill->delete();

        return to_route('bills.index')->with('success', "Bill {$bill->bill_number} deleted.");
    }

    public function attachment(Bill $bill): StreamedResponse
    {
        abort_unless($bill->attachment_path, 404);

        return $this->attachments->response($bill->attachment_path, $bill->attachment_name ?? 'bill');
    }

    private function form(?Bill $bill, array $extra): Response
    {
        $company = auth()->user()->currentCompany;

        // Inactive vendors stay selectable when editing a bill that already uses them.
        $vendors = Contact::ofType(Contact::VENDOR)
            ->where(fn ($q) => $q->where('is_active', true)->when($bill, fn ($q) => $q->orWhere('id', $bill->contact_id)))
            ->orderBy('display_name')
            ->get(['id', 'display_name', 'company_name', 'gstin', 'gst_treatment', 'place_of_supply_id', 'payment_term_id']);

        $items = Item::with('unit:id,name')
            ->where('is_active', true)
            ->where('is_purchasable', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Item $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'description' => $i->purchase_description,
                'hsn_sac' => $i->hsn_sac,
                'unit' => $i->unit?->name,
                'rate' => $i->purchase_price,
                'tax_preference' => $i->tax_preference,
                'tax_rate_id' => $i->tax_rate_id,
            ]);

        return Inertia::render('bills/form', $extra + [
            'bill' => $bill ? $bill->toArray() + ['has_attachment' => (bool) $bill->attachment_path] : null,
            'vendors' => $vendors,
            'items' => $items,
            'taxRates' => TaxRate::orderBy('rate')->get(['id', 'name', 'rate']),
            'defaultTaxRateId' => TaxRate::where('is_default', true)->value('id'),
            'paymentTerms' => PaymentTerm::orderBy('days')->get(['id', 'name', 'days']),
            'states' => CompanySetupController::stateOptions(),
            'taxPreferences' => config('khataflow.tax_preferences'),
            'taxChargingTreatments' => Bill::TAX_CHARGING_TREATMENTS,
            'settings' => [
                'state_id' => $company->state_id,
                'round_off' => (bool) $company->round_off_total,
            ],
        ]);
    }
}
