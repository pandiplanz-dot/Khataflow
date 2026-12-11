<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreditNoteRequest;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\TaxRate;
use App\Services\CreditNoteService;
use App\Services\DocumentPdf;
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
 * Credit notes against sent invoices. Each is applied to its invoice when issued.
 */
class CreditNoteController extends Controller implements HasMiddleware
{
    public function __construct(private CreditNoteService $creditNotes) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:credit_notes.view', only: ['index', 'show', 'pdf']),
            new Middleware('permission:credit_notes.create', only: ['create', 'store']),
            new Middleware('permission:credit_notes.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $notes = CreditNote::with('invoice:id,invoice_number')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('credit_note_number', 'like', "%{$search}%")
                ->orWhere('customer_name', 'like', "%{$search}%")
                ->orWhereHas('invoice', fn ($q) => $q->where('invoice_number', 'like', "%{$search}%"))))
            ->orderByDesc('credit_note_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (CreditNote $n) => [
                'id' => $n->id,
                'credit_note_number' => $n->credit_note_number,
                'credit_note_date' => $n->credit_note_date->format('Y-m-d'),
                'customer_name' => $n->customer_name,
                'invoice' => ['id' => $n->invoice_id, 'number' => $n->invoice?->invoice_number],
                'reason' => config('khataflow.credit_note_reasons')[$n->reason] ?? $n->reason,
                'total' => $n->total,
            ]);

        return Inertia::render('credit-notes/index', [
            'creditNotes' => $notes,
            'filters' => ['search' => $search],
        ]);
    }

    /** The form starts from an invoice: its customer, tax treatment and lines. */
    public function create(Request $request, NumberSeries $numbers): Response|RedirectResponse
    {
        $invoice = Invoice::with('items')->find($request->integer('invoice'));
        if (! $invoice || ! in_array($invoice->status, Invoice::UNPAID, true)) {
            return to_route('invoices.index', ['status' => 'unpaid'])
                ->with('error', 'Open a sent, unpaid invoice and choose “Create credit note” from it.');
        }

        $company = $request->user()->currentCompany;

        return Inertia::render('credit-notes/form', [
            'invoice' => $invoice->only(['id', 'invoice_number', 'invoice_date', 'customer_name', 'customer_gstin', 'total', 'balance_due', 'is_inter_state', 'charges_tax'])
                + ['items' => $invoice->items],
            'taxRates' => TaxRate::orderBy('rate')->get(['id', 'name', 'rate']),
            'defaultTaxRateId' => TaxRate::where('is_default', true)->value('id'),
            'taxPreferences' => config('khataflow.tax_preferences'),
            'reasons' => config('khataflow.credit_note_reasons'),
            'nextNumber' => $numbers->preview($company, 'credit_note', today()),
            'roundOff' => (bool) $company->round_off_total,
        ]);
    }

    public function store(CreditNoteRequest $request): RedirectResponse
    {
        $note = $this->creditNotes->create(
            $request->user()->currentCompany,
            $request->user(),
            $request->invoice(),
            $request->creditNoteData(),
            $request->lines(),
        );

        return to_route('credit-notes.show', $note)
            ->with('success', "Credit note {$note->credit_note_number} issued and applied to {$note->invoice->invoice_number}.");
    }

    public function show(Request $request, CreditNote $creditNote): Response
    {
        $creditNote->load(['items', 'placeOfSupply:id,name,gst_code', 'invoice:id,invoice_number,invoice_date']);
        $company = $request->user()->currentCompany->load('state');

        return Inertia::render('credit-notes/show', [
            'creditNote' => $creditNote,
            'reason' => config('khataflow.credit_note_reasons')[$creditNote->reason] ?? $creditNote->reason,
            'company' => [
                'name' => $company->legal_name ?: $company->name,
                'gstin' => $company->gstin,
                'address' => $company->addressLines(),
                'logo_url' => $company->logo_url,
            ],
            'amountInWords' => AmountInWords::rupees($creditNote->total),
        ]);
    }

    public function destroy(CreditNote $creditNote): RedirectResponse
    {
        $this->creditNotes->delete($creditNote);

        return to_route('credit-notes.index')
            ->with('success', "Credit note {$creditNote->credit_note_number} deleted. The invoice balance is restored.");
    }

    public function pdf(Request $request, CreditNote $creditNote, DocumentPdf $pdf): HttpResponse
    {
        $document = $pdf->creditNote($creditNote);
        $filename = DocumentPdf::filename($creditNote->credit_note_number);

        return $request->boolean('download') ? $document->download($filename) : $document->stream($filename);
    }
}
