<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Contact;
use App\Models\CreditNote;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\AuditLog;
use App\Services\CustomerPortal;
use App\Services\DocumentPdf;
use App\Services\Ledger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The customer portal: a read-only view of one customer's documents, opened with their private
 * link and no login. Every query is written without the signed-in company scope and filtered by
 * the link's customer, so it behaves the same whoever (or no one) is signed in.
 */
class PortalController extends Controller
{
    private const HIDDEN_INVOICE = [Invoice::DRAFT, Invoice::VOID];

    public function __construct(private CustomerPortal $portal) {}

    public function show(string $token): Response
    {
        $contact = $this->contact($token);
        $company = Company::with('state')->findOrFail($contact->company_id);

        if (! $contact->portal_last_viewed_at || $contact->portal_last_viewed_at->lt(now()->subMinutes(10))) {
            app(AuditLog::class)->withoutLogging(fn () => $contact->forceFill(['portal_last_viewed_at' => now()])->saveQuietly());
        }

        $invoices = $this->of(Invoice::class, $contact)->whereNotIn('status', self::HIDDEN_INVOICE)
            ->orderByDesc('invoice_date')->orderByDesc('id')->limit(100)->get();

        return Inertia::render('portal/show', [
            'token' => $token,
            'company' => [
                'name' => $company->legal_name ?: $company->name,
                'gstin' => $company->gstin,
                'address' => $company->addressLines(),
                'email' => $company->email,
                'phone' => $company->phone,
                'logo_url' => $company->logo_url,
                'bank' => array_filter([
                    'Bank' => $company->bank_name,
                    'Account name' => $company->bank_account_name,
                    'Account number' => $company->bank_account_number,
                    'IFSC' => $company->bank_ifsc,
                    'UPI' => $company->upi_id,
                ]),
            ],
            'customer' => $contact->only(['display_name', 'gstin']),
            'summary' => [
                'outstanding' => Ledger::rupees($invoices->whereIn('status', Invoice::UNPAID)->sum(fn ($i) => Ledger::paise($i->balance_due))),
                'overdue' => Ledger::rupees($invoices->whereIn('status', Invoice::UNPAID)->filter(fn ($i) => $i->due_date->lt(today()))->sum(fn ($i) => Ledger::paise($i->balance_due))),
            ],
            'invoices' => $invoices->map(fn (Invoice $i) => $i->only(['id', 'invoice_number', 'invoice_date', 'due_date', 'total', 'balance_due', 'display_status'])),
            'estimates' => $this->of(Estimate::class, $contact)->where('status', '!=', Estimate::DRAFT)
                ->orderByDesc('estimate_date')->limit(50)->get()
                ->map(fn (Estimate $e) => $e->only(['id', 'estimate_number', 'estimate_date', 'expiry_date', 'total', 'status', 'display_status'])),
            'creditNotes' => $this->of(CreditNote::class, $contact)->orderByDesc('credit_note_date')->limit(50)->get()
                ->map(fn (CreditNote $n) => $n->only(['id', 'credit_note_number', 'credit_note_date', 'total'])),
            'payments' => $this->of(Payment::class, $contact)->with(['mode' => fn ($q) => $q->withoutGlobalScope('company')])
                ->orderByDesc('payment_date')->limit(50)->get()
                ->map(fn (Payment $p) => [
                    'id' => $p->id,
                    'payment_number' => $p->payment_number,
                    'payment_date' => $p->payment_date->toDateString(),
                    'mode' => $p->mode?->name,
                    'amount' => $p->amount,
                ]),
        ]);
    }

    public function invoicePdf(string $token, int $invoice, DocumentPdf $pdf): HttpResponse
    {
        $doc = $this->of(Invoice::class, $this->contact($token))->whereNotIn('status', self::HIDDEN_INVOICE)->findOrFail($invoice);

        return $pdf->invoice($doc)->stream(DocumentPdf::filename($doc->invoice_number));
    }

    public function estimatePdf(string $token, int $estimate, DocumentPdf $pdf): HttpResponse
    {
        $doc = $this->of(Estimate::class, $this->contact($token))->where('status', '!=', Estimate::DRAFT)->findOrFail($estimate);

        return $pdf->estimate($doc)->stream(DocumentPdf::filename($doc->estimate_number));
    }

    public function creditNotePdf(string $token, int $creditNote, DocumentPdf $pdf): HttpResponse
    {
        $doc = $this->of(CreditNote::class, $this->contact($token))->findOrFail($creditNote);

        return $pdf->creditNote($doc)->stream(DocumentPdf::filename($doc->credit_note_number));
    }

    /** The customer accepts or declines a sent estimate that has not expired. */
    public function respond(Request $request, string $token, int $estimate): RedirectResponse
    {
        $contact = $this->contact($token);
        $action = $request->validate(['action' => ['required', 'in:accept,decline']])['action'];
        $doc = $this->of(Estimate::class, $contact)->findOrFail($estimate);

        if ($doc->status !== Estimate::SENT || $doc->expiry_date?->lt(today())) {
            return back()->with('error', 'This estimate can no longer be answered here. Please contact us.');
        }

        $audit = app(AuditLog::class);
        $audit->actingAs("{$contact->display_name} (portal)", fn () => $doc->update([
            'status' => $action === 'accept' ? Estimate::ACCEPTED : Estimate::DECLINED,
        ]));

        return back()->with('success', $action === 'accept'
            ? "Thank you. Estimate {$doc->estimate_number} is accepted; we will be in touch."
            : "Estimate {$doc->estimate_number} is declined. Thank you for letting us know.");
    }

    private function contact(string $token): Contact
    {
        $contact = $this->portal->find($token);
        abort_if($contact === null, 404);

        return $contact;
    }

    /** @param  class-string<Model>  $model */
    private function of(string $model, Contact $contact): Builder
    {
        return $model::withoutGlobalScope('company')
            ->where('company_id', $contact->company_id)
            ->where('contact_id', $contact->id);
    }
}
