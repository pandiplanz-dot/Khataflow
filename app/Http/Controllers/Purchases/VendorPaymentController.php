<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Http\Requests\VendorPaymentRequest;
use App\Models\Bill;
use App\Models\Contact;
use App\Models\PaymentMode;
use App\Models\VendorPayment;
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
 * Payments made to vendors, applied to their open bills.
 */
class VendorPaymentController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:vendor_payments.view', only: ['index']),
            new Middleware('permission:vendor_payments.create', only: ['create', 'store']),
            new Middleware('permission:vendor_payments.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $payments = VendorPayment::with(['contact:id,display_name', 'mode:id,name', 'allocations.bill:id,bill_number'])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('payment_number', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhereHas('contact', fn ($q) => $q->where('display_name', 'like', "%{$search}%"))))
            ->orderByDesc('payment_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (VendorPayment $p) => [
                'id' => $p->id,
                'payment_number' => $p->payment_number,
                'payment_date' => $p->payment_date->format('Y-m-d'),
                'vendor' => $p->contact?->display_name,
                'mode' => $p->mode?->name,
                'reference' => $p->reference,
                'amount' => $p->amount,
                'bills' => $p->allocations->map(fn ($a) => ['id' => $a->bill_id, 'number' => $a->bill?->bill_number]),
            ]);

        return Inertia::render('vendor-payments/index', [
            'payments' => $payments,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request, NumberSeries $numbers): Response
    {
        $company = $request->user()->currentCompany;
        $preselected = $request->integer('bill') ? Bill::find($request->integer('bill')) : null;

        // Vendors the company owes, each with their unpaid bills (oldest due first).
        $unpaid = Bill::unpaid()->orderBy('due_date')->orderBy('id')
            ->get(['id', 'contact_id', 'bill_number', 'bill_date', 'due_date', 'total', 'balance_due', 'status'])
            ->groupBy('contact_id');

        $vendors = Contact::ofType(Contact::VENDOR)
            ->whereIn('id', $unpaid->keys())
            ->orderBy('display_name')
            ->get(['id', 'display_name'])
            ->map(fn (Contact $c) => [
                'id' => $c->id,
                'display_name' => $c->display_name,
                'bills' => $unpaid->get($c->id)->map(fn (Bill $b) => $b->only(['id', 'bill_number', 'bill_date', 'due_date', 'total', 'balance_due', 'display_status']))->values(),
            ]);

        return Inertia::render('vendor-payments/form', [
            'vendors' => $vendors,
            'modes' => PaymentMode::orderBy('id')->get(['id', 'name']),
            'nextNumber' => $numbers->preview($company, 'vendor_payment', today()),
            'preselected' => $preselected && in_array($preselected->status, Bill::UNPAID, true)
                ? ['contact_id' => $preselected->contact_id, 'bill_id' => $preselected->id]
                : null,
        ]);
    }

    public function store(VendorPaymentRequest $request, NumberSeries $numbers): RedirectResponse
    {
        $company = $request->user()->currentCompany;
        $data = $request->validated();

        $payment = DB::transaction(function () use ($company, $request, $data, $numbers) {
            // Lock the bills so two payments cannot both pay the same balance.
            $bills = Bill::whereIn('id', array_column($data['allocations'], 'bill_id'))->lockForUpdate()->get()->keyBy('id');
            foreach ($data['allocations'] as $allocation) {
                abort_if((float) $allocation['amount'] > (float) $bills[$allocation['bill_id']]->balance_due, 422, 'Bill balance changed. Reload and try again.');
            }

            $payment = VendorPayment::create([
                'contact_id' => $data['contact_id'],
                'payment_number' => $numbers->next($company, 'vendor_payment', Carbon::parse($data['payment_date']),
                    fn (string $n) => VendorPayment::where('payment_number', $n)->exists()),
                'payment_date' => $data['payment_date'],
                'payment_mode_id' => $data['payment_mode_id'] ?? null,
                'reference' => $data['reference'] ?? null,
                'amount' => $data['amount'],
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            foreach ($data['allocations'] as $allocation) {
                $payment->allocations()->create($allocation);
                $bills[$allocation['bill_id']]->refreshPaymentStatus();
            }

            return $payment;
        });

        $redirect = $request->input('return_to_bill') && count($data['allocations']) === 1
            ? to_route('bills.show', $data['allocations'][0]['bill_id'])
            : to_route('vendor-payments.index');

        return $redirect->with('success', "Payment {$payment->payment_number} recorded.");
    }

    public function destroy(VendorPayment $vendorPayment): RedirectResponse
    {
        DB::transaction(function () use ($vendorPayment) {
            $bills = Bill::whereIn('id', $vendorPayment->allocations()->pluck('bill_id'))->lockForUpdate()->get();
            $vendorPayment->delete(); // allocations cascade
            $bills->each->refreshPaymentStatus();
        });

        return back()->with('success', "Payment {$vendorPayment->payment_number} deleted. The bills are unpaid again.");
    }
}
