<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Organization\AuditLogController;
use App\Http\Controllers\Sales\Concerns\SalesFormOptions;
use App\Http\Requests\InvoiceRequest;
use App\Mail\InvoiceMail;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\ReminderRule;
use App\Services\AuditLog;
use App\Services\DocumentPdf;
use App\Services\InvoiceService;
use App\Services\NumberSeries;
use App\Services\PaymentReminders;
use App\Support\AmountInWords;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Sales invoices. Invoices are company-scoped by the model, so another company's invoice is a 404.
 */
class InvoiceController extends Controller implements HasMiddleware
{
    use SalesFormOptions;

    public function __construct(private InvoiceService $invoices) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:invoices.view', only: ['index', 'show', 'pdf']),
            new Middleware('permission:invoices.create', only: ['create', 'store']),
            new Middleware('permission:invoices.edit', only: ['edit', 'update', 'markSent', 'void']),
            new Middleware('permission:invoices.delete', only: ['destroy']),
            new Middleware('permission:invoices.send', only: ['send', 'remind']),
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
        $invoice->load(['items', 'placeOfSupply:id,name,gst_code', 'contact:id,email,display_name', 'allocations.payment.mode', 'creditNotes', 'estimate:id,invoice_id,estimate_number']);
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
            'creditNotes' => $invoice->creditNotes->map(fn ($n) => [
                'id' => $n->id,
                'credit_note_number' => $n->credit_note_number,
                'credit_note_date' => $n->credit_note_date->format('Y-m-d'),
                'reason' => config('khataflow.credit_note_reasons')[$n->reason] ?? $n->reason,
                'total' => $n->total,
            ]),
            'amountInWords' => AmountInWords::rupees($invoice->total),
            'canEdit' => $invoice->isEditable(),
            'reminder' => in_array($invoice->status, Invoice::UNPAID, true) ? app(PaymentReminders::class)->manualTemplate($invoice) : null,
            'reminders' => \DB::table('invoice_reminders as r')->leftJoin('reminder_rules as rr', 'rr.id', '=', 'r.reminder_rule_id')
                ->leftJoin('users as u', 'u.id', '=', 'r.sent_by')
                ->where('r.invoice_id', $invoice->id)->orderByDesc('r.sent_at')
                ->get(['r.id', 'r.sent_to', 'r.sent_at', 'rr.days', 'r.reminder_rule_id', 'u.name as sent_by'])
                ->map(fn ($r) => [
                    'id' => $r->id,
                    'sent_to' => $r->sent_to,
                    'sent_at' => Carbon::parse($r->sent_at)->toIso8601String(),
                    'kind' => $r->reminder_rule_id ? (new ReminderRule(['days' => $r->days]))->label() : 'Sent by '.($r->sent_by ?? 'a user'),
                ]),
            'history' => ActivityLog::where('subject_type', 'invoice')->where('subject_id', $invoice->id)->latest('id')->limit(50)->get()
                ->map(fn (ActivityLog $log) => AuditLogController::present($log)),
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
        if ($invoice->allocations()->exists() || $invoice->creditNotes()->exists()) {
            return back()->with('error', 'This invoice has payments or credit notes. Delete those before voiding it.');
        }

        $invoice->update(['status' => Invoice::VOID, 'voided_at' => now(), 'balance_due' => 0]);

        return back()->with('success', "Invoice {$invoice->invoice_number} voided.");
    }

    public function pdf(Request $request, Invoice $invoice, DocumentPdf $pdf): HttpResponse
    {
        $document = $pdf->invoice($invoice);
        $filename = DocumentPdf::filename($invoice->invoice_number);

        return $request->boolean('download') ? $document->download($filename) : $document->stream($filename);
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

        app(AuditLog::class)->action($invoice, 'emailed', ['to' => $data['to']]);

        return back()->with('success', "Invoice {$invoice->invoice_number} emailed to {$data['to']}.");
    }

    public function remind(Request $request, Invoice $invoice, PaymentReminders $reminders): RedirectResponse
    {
        if (! in_array($invoice->status, Invoice::UNPAID, true) || (float) $invoice->balance_due <= 0) {
            return back()->with('error', 'Reminders can only be sent for unpaid invoices.');
        }

        $data = $request->validate([
            'to' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:200'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        if (! $reminders->send($invoice, $data['to'], $data['subject'], $data['message'], null, $request->user())) {
            return back()->with('error', 'The reminder could not be sent. Check the mail settings and try again.');
        }

        return back()->with('success', "Reminder for {$invoice->invoice_number} emailed to {$data['to']}.");
    }

    private function form(?Invoice $invoice, array $extra): Response
    {
        return Inertia::render('invoices/form', $extra + ['invoice' => $invoice] + $this->salesFormOptions($invoice?->contact_id));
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
