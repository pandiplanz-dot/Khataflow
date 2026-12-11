<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentRequest;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMode;
use App\Services\NumberSeries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payments received from customers. Payments are company-scoped by the model.
 */
class PaymentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:payments.view', only: ['index']),
            new Middleware('permission:payments.create', only: ['create', 'store']),
            new Middleware('permission:payments.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $payments = Payment::with(['contact:id,display_name', 'mode:id,name', 'allocations.invoice:id,invoice_number'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('payment_number', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhereHas('contact', fn ($q) => $q->where('display_name', 'like', "%{$search}%"))))
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Payment $p) => [
                'id' => $p->id,
                'payment_number' => $p->payment_number,
                'payment_date' => $p->payment_date->format('Y-m-d'),
                'customer' => $p->contact?->display_name,
                'mode' => $p->mode?->name,
                'reference' => $p->reference,
                'amount' => $p->amount,
                'invoices' => $p->allocations->map(fn ($a) => ['id' => $a->invoice_id, 'number' => $a->invoice?->invoice_number]),
            ]);

        return Inertia::render('payments/index', [
            'payments' => $payments,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request, NumberSeries $numbers): Response
    {
        $company = $request->user()->currentCompany;
        $preselected = $request->integer('invoice') ? Invoice::find($request->integer('invoice')) : null;

        // Customers who owe money, each with their unpaid invoices (oldest first).
        $unpaid = Invoice::unpaid()->orderBy('due_date')->orderBy('id')
            ->get(['id', 'contact_id', 'invoice_number', 'invoice_date', 'due_date', 'total', 'balance_due', 'status'])
            ->groupBy('contact_id');

        $customers = Contact::ofType(Contact::CUSTOMER)
            ->whereIn('id', $unpaid->keys())
            ->orderBy('display_name')
            ->get(['id', 'display_name'])
            ->map(fn (Contact $c) => [
                'id' => $c->id,
                'display_name' => $c->display_name,
                'invoices' => $unpaid->get($c->id)->map(fn (Invoice $i) => $i->only(['id', 'invoice_number', 'invoice_date', 'due_date', 'total', 'balance_due', 'display_status']))->values(),
            ]);

        return Inertia::render('payments/form', [
            'customers' => $customers,
            'modes' => PaymentMode::orderBy('id')->get(['id', 'name']),
            'nextNumber' => $numbers->preview($company, 'payment', today()),
            'preselected' => $preselected && in_array($preselected->status, Invoice::UNPAID, true)
                ? ['contact_id' => $preselected->contact_id, 'invoice_id' => $preselected->id]
                : null,
        ]);
    }

    public function store(PaymentRequest $request, NumberSeries $numbers): RedirectResponse
    {
        $company = $request->user()->currentCompany;
        $data = $request->validated();

        $payment = DB::transaction(function () use ($company, $request, $data, $numbers) {
            // Lock the invoices so two payments cannot both take the same balance.
            $invoices = Invoice::whereIn('id', array_column($data['allocations'], 'invoice_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($data['allocations'] as $allocation) {
                abort_if((float) $allocation['amount'] > (float) $invoices[$allocation['invoice_id']]->balance_due, 422, 'Invoice balance changed. Reload and try again.');
            }

            $payment = Payment::create([
                'contact_id' => $data['contact_id'],
                'payment_number' => $numbers->next($company, 'payment', Carbon::parse($data['payment_date']),
                    fn (string $n) => Payment::where('payment_number', $n)->exists()),
                'payment_date' => $data['payment_date'],
                'payment_mode_id' => $data['payment_mode_id'] ?? null,
                'reference' => $data['reference'] ?? null,
                'amount' => $data['amount'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            foreach ($data['allocations'] as $allocation) {
                $payment->allocations()->create($allocation);
                $invoices[$allocation['invoice_id']]->refreshPaymentStatus();
            }

            return $payment;
        });

        $redirect = $request->input('return_to_invoice') && count($data['allocations']) === 1
            ? to_route('invoices.show', $data['allocations'][0]['invoice_id'])
            : to_route('payments.index');

        return $redirect->with('success', "Payment {$payment->payment_number} recorded.");
    }

    public function destroy(Payment $payment): RedirectResponse
    {
        DB::transaction(function () use ($payment) {
            $invoices = Invoice::whereIn('id', $payment->allocations()->pluck('invoice_id'))->lockForUpdate()->get();
            $payment->delete(); // allocations cascade
            $invoices->each->refreshPaymentStatus();
        });

        return back()->with('success', "Payment {$payment->payment_number} deleted. The invoices are unpaid again.");
    }
}
