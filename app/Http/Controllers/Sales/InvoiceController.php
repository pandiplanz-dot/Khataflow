<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Organization\CompanySetupController;
use App\Http\Requests\InvoiceRequest;
use App\Mail\InvoiceMail;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\PaymentTerm;
use App\Models\TaxRate;
use App\Services\InvoicePdf;
use App\Services\InvoiceService;
use App\Services\NumberSeries;
use App\Support\AmountInWords;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Sales invoices. Invoices are company-scoped by the model, so another company's invoice is a 404.
 */
class InvoiceController extends Controller implements HasMiddleware
{
    public function __construct(private InvoiceService $invoices) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:invoices.view', only: ['index', 'show', 'pdf']),
            new Middleware('permission:invoices.create', only: ['create', 'store']),
            new Middleware('permission:invoices.edit', only: ['edit', 'update', 'markSent', 'void']),
            new Middleware('permission:invoices.delete', only: ['destroy']),
            new Middleware('permission:invoices.send', only: ['send']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $statuses = ['all', 'draft', 'unpaid', 'overdue', 'paid', 'void'];
        $status = in_array($request->query('status'), $statuses, true) ? $request->query('status') : 'all';

        $invoices = Invoice::query()
            ->when($status === 'draft', fn ($q) => $q->where('status', Invoice::DRAFT))
            ->when($status === 'unpaid', fn ($q) => $q->unpaid())
            ->when($status === 'overdue', fn ($q) => $q->overdue())
            ->when($status === 'paid', fn ($q) => $q->where('status', Invoice::PAID))
            ->when($status === 'void', fn ($q) => $q->where('status', Invoice::VOID))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('invoice_number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")))
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Invoice $i) => $i->only(['id', 'invoice_number', 'invoice_date', 'due_date', 'customer_name', 'total', 'balance_due', 'display_status']));

        return Inertia::render('invoices/index', [
            'invoices' => $invoices,
            'filters' => ['search' => $search, 'status' => $status],
            'summary' => [
                'outstanding' => Invoice::unpaid()->sum('balance_due'),
                'overdue' => Invoice::overdue()->sum('balance_due'),
                'drafts' => Invoice::where('status', Invoice::DRAFT)->count(),
            ],
        ]);
    }

    public function create(Request $request, NumberSeries $numbers): Response
    {
        $company = $request->user()->currentCompany;

        return $this->form(null, [
            'nextNumber' => $numbers->preview($company, 'invoice', today()),
            'preselectedCustomerId' => $request->integer('customer') ?: null,
        ]);
    }

    public function store(InvoiceRequest $request): RedirectResponse
    {
        $invoice = $this->invoices->create(
            $request->user()->currentCompany,
            $request->user(),
            $request->invoiceData(),
            $request->lines(),
            $request->boolean('auto_number'),
        );

        return to_route('invoices.show', $invoice)->with('success', "Invoice {$invoice->invoice_number} saved as draft.");
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        $invoice->load(['items', 'placeOfSupply:id,name,gst_code', 'contact:id,email,display_name', 'allocations.payment.mode']);
        $company = $request->user()->currentCompany->load('state');

        return Inertia::render('invoices/show', [
            'invoice' => $invoice,
            'company' => [
                'name' => $company->legal_name ?: $company->name,
                'gstin' => $company->gstin,
                'address' => $company->addressLines(),
                'logo_url' => $company->logo_url,
            ],
            'payments' => $invoice->allocations->map(fn ($a) => [
                'id' => $a->payment->id,
                'payment_number' => $a->payment->payment_number,
                'payment_date' => $a->payment->payment_date->format('Y-m-d'),
                'mode' => $a->payment->mode?->name,
                'reference' => $a->payment->reference,
                'amount' => $a->amount,
            ]),
            'amountInWords' => AmountInWords::rupees($invoice->total),
            'canEdit' => $invoice->isEditable(),
            'email' => [
                'to' => $invoice->contact?->email ?? '',
                'subject' => "Invoice {$invoice->invoice_number} from {$company->name}",
                'message' => $this->emailBody($invoice, $company->name),
            ],
        ]);
    }

    public function edit(Invoice $invoice): Response|RedirectResponse
    {
        if (! $invoice->isEditable()) {
            return to_route('invoices.show', $invoice)->with('error', 'Paid, part-paid and void invoices cannot be edited.');
        }

        return $this->form($invoice->load('items'), []);
    }

    public function update(InvoiceRequest $request, Invoice $invoice): RedirectResponse
    {
        if (! $invoice->isEditable()) {
            return to_route('invoices.show', $invoice)->with('error', 'Paid, part-paid and void invoices cannot be edited.');
        }

        $this->invoices->update($invoice, $request->user()->currentCompany, $request->invoiceData(), $request->lines());

        return to_route('invoices.show', $invoice)->with('success', "Invoice {$invoice->invoice_number} updated.");
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        if ($invoice->status !== Invoice::DRAFT) {
            return back()->with('error', 'Only draft invoices can be deleted. Void a sent invoice instead, so the number stays accounted for.');
        }

        $invoice->delete();

        return to_route('invoices.index')->with('success', "Draft {$invoice->invoice_number} deleted.");
    }

    public function markSent(Invoice $invoice): RedirectResponse
    {
        if ($invoice->status === Invoice::DRAFT) {
            $invoice->update(['status' => Invoice::SENT, 'sent_at' => now()]);
        }

        return back()->with('success', "Invoice {$invoice->invoice_number} marked as sent.");
    }

    public function void(Invoice $invoice): RedirectResponse
    {
        if ($invoice->allocations()->exists()) {
            return back()->with('error', 'This invoice has payments. Delete those payments before voiding it.');
        }

        $invoice->update(['status' => Invoice::VOID, 'voided_at' => now(), 'balance_due' => 0]);

        return back()->with('success', "Invoice {$invoice->invoice_number} voided.");
    }

    public function pdf(Request $request, Invoice $invoice, InvoicePdf $pdf): HttpResponse
    {
        $document = $pdf->make($invoice);

        return $request->boolean('download')
            ? $document->download($pdf->filename($invoice))
            : $document->stream($pdf->filename($invoice));
    }

    public function send(Request $request, Invoice $invoice): RedirectResponse
    {
        if ($invoice->status === Invoice::VOID) {
            return back()->with('error', 'A void invoice cannot be sent.');
        }

        $data = $request->validate([
            'to' => ['required', 'email', 'max:255'],
            'cc' => ['nullable', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        Mail::to($data['to'])
            ->cc(array_filter([$data['cc'] ?? null]))
            ->send(new InvoiceMail($invoice, $data['subject'], $data['message']));

        $invoice->update([
            'status' => $invoice->status === Invoice::DRAFT ? Invoice::SENT : $invoice->status,
            'sent_at' => now(),
        ]);

        return back()->with('success', "Invoice {$invoice->invoice_number} emailed to {$data['to']}.");
    }

    private function form(?Invoice $invoice, array $extra): Response
    {
        $company = auth()->user()->currentCompany;

        // Inactive customers stay selectable when editing an invoice that already uses them.
        $customers = Contact::ofType(Contact::CUSTOMER)
            ->where(fn ($q) => $q->where('is_active', true)->when($invoice, fn ($q) => $q->orWhere('id', $invoice->contact_id)))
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

        return Inertia::render('invoices/form', $extra + [
            'invoice' => $invoice,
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
        ]);
    }

    private function emailBody(Invoice $invoice, string $companyName): string
    {
        $amount = Money::inr($invoice->balance_due);

        return "Dear {$invoice->customer_name},\n\n"
            ."Please find attached invoice {$invoice->invoice_number} for {$amount}, due on {$invoice->due_date->format('d M Y')}.\n\n"
            ."Thank you for your business.\n\n"
            ."Regards,\n{$companyName}";
    }
}
