<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\SalesFormOptions;
use App\Http\Requests\EstimateRequest;
use App\Models\Estimate;
use App\Services\DocumentPdf;
use App\Services\EstimateService;
use App\Services\NumberSeries;
use App\Support\AmountInWords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Estimates (quotes). Accepted ones are converted into draft invoices.
 */
class EstimateController extends Controller implements HasMiddleware
{
    use SalesFormOptions;

    public function __construct(private EstimateService $estimates) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:estimates.view', only: ['index', 'show', 'pdf']),
            new Middleware('permission:estimates.create', only: ['create', 'store']),
            new Middleware('permission:estimates.edit', only: ['edit', 'update', 'markStatus']),
            new Middleware('permission:estimates.delete', only: ['destroy']),
            // Converting creates an invoice, so it needs both permissions.
            new Middleware(['permission:estimates.edit', 'permission:invoices.create'], only: ['convert']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $statuses = ['all', 'draft', 'sent', 'accepted', 'declined', 'invoiced'];
        $status = in_array($request->query('status'), $statuses, true) ? $request->query('status') : 'all';

        $estimates = Estimate::query()
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('estimate_number', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")))
            ->orderByDesc('estimate_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Estimate $e) => $e->only(['id', 'estimate_number', 'reference', 'estimate_date', 'expiry_date', 'customer_name', 'total', 'display_status']));

        return Inertia::render('estimates/index', [
            'estimates' => $estimates,
            'filters' => ['search' => $search, 'status' => $status],
            'summary' => [
                'open' => Estimate::whereIn('status', [Estimate::DRAFT, Estimate::SENT])->sum('total'),
                'accepted' => Estimate::where('status', Estimate::ACCEPTED)->sum('total'),
                'invoicedThisMonth' => Estimate::where('status', Estimate::INVOICED)
                    ->where('updated_at', '>=', today()->startOfMonth())->count(),
            ],
        ]);
    }

    public function create(Request $request, NumberSeries $numbers): Response
    {
        return $this->form(null, [
            'nextNumber' => $numbers->preview($request->user()->currentCompany, 'estimate', today()),
            'preselectedCustomerId' => $request->integer('customer') ?: null,
        ]);
    }

    public function store(EstimateRequest $request): RedirectResponse
    {
        $estimate = $this->estimates->create($request->user()->currentCompany, $request->user(), $request->estimateData(), $request->lines());

        return to_route('estimates.show', $estimate)->with('success', "Estimate {$estimate->estimate_number} saved as draft.");
    }

    public function show(Request $request, Estimate $estimate): Response
    {
        $estimate->load(['items', 'placeOfSupply:id,name,gst_code', 'invoice:id,invoice_number']);
        $company = $request->user()->currentCompany->load('state');

        return Inertia::render('estimates/show', [
            'estimate' => $estimate,
            'company' => [
                'name' => $company->legal_name ?: $company->name,
                'gstin' => $company->gstin,
                'address' => $company->addressLines(),
                'logo_url' => $company->logo_url,
            ],
            'amountInWords' => AmountInWords::rupees($estimate->total),
            'canEdit' => $estimate->isEditable(),
        ]);
    }

    public function edit(Estimate $estimate): Response|RedirectResponse
    {
        if (! $estimate->isEditable()) {
            return to_route('estimates.show', $estimate)->with('error', 'An invoiced estimate cannot be changed. Edit the invoice instead.');
        }

        return $this->form($estimate->load('items'), []);
    }

    public function update(EstimateRequest $request, Estimate $estimate): RedirectResponse
    {
        if (! $estimate->isEditable()) {
            return to_route('estimates.show', $estimate)->with('error', 'An invoiced estimate cannot be changed. Edit the invoice instead.');
        }

        $this->estimates->update($estimate, $request->user()->currentCompany, $request->estimateData(), $request->lines());

        return to_route('estimates.show', $estimate)->with('success', "Estimate {$estimate->estimate_number} updated.");
    }

    public function destroy(Estimate $estimate): RedirectResponse
    {
        if (! $estimate->isEditable()) {
            return back()->with('error', 'An invoiced estimate is kept as a record and cannot be deleted.');
        }

        $estimate->delete();

        return to_route('estimates.index')->with('success', "Estimate {$estimate->estimate_number} deleted.");
    }

    /** Mark the estimate sent, accepted or declined (or back to draft). */
    public function markStatus(Request $request, Estimate $estimate): RedirectResponse
    {
        $status = $request->validate([
            'status' => ['required', 'in:'.implode(',', [Estimate::DRAFT, Estimate::SENT, Estimate::ACCEPTED, Estimate::DECLINED])],
        ])['status'];

        if (! $estimate->isEditable()) {
            return back()->with('error', 'This estimate has already been invoiced.');
        }

        $estimate->update(['status' => $status, 'sent_at' => $status === Estimate::SENT ? now() : $estimate->sent_at]);
        $label = config('khataflow.estimate_statuses')[$status];

        return back()->with('success', "Estimate {$estimate->estimate_number} marked as ".strtolower($label).'.');
    }

    public function convert(Request $request, Estimate $estimate): RedirectResponse
    {
        if (! $estimate->isEditable()) {
            return to_route('invoices.show', $estimate->invoice_id)->with('error', 'This estimate has already been invoiced.');
        }

        $invoice = $this->estimates->convertToInvoice($estimate, $request->user()->currentCompany, $request->user());

        return to_route('invoices.show', $invoice)
            ->with('success', "Draft invoice {$invoice->invoice_number} created from estimate {$estimate->estimate_number}.");
    }

    public function pdf(Request $request, Estimate $estimate, DocumentPdf $pdf): HttpResponse
    {
        $document = $pdf->estimate($estimate);
        $filename = DocumentPdf::filename($estimate->estimate_number);

        return $request->boolean('download') ? $document->download($filename) : $document->stream($filename);
    }

    private function form(?Estimate $estimate, array $extra): Response
    {
        return Inertia::render('estimates/form', $extra + ['estimate' => $estimate] + $this->salesFormOptions($estimate?->contact_id));
    }
}
