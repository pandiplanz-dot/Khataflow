<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Sales\Concerns\SalesFormOptions;
use App\Http\Requests\RecurringInvoiceRequest;
use App\Models\RecurringInvoice;
use App\Services\RecurringInvoiceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Recurring invoice profiles. Viewing needs invoices.view; changing them needs invoices.create,
 * since a profile creates invoices.
 */
class RecurringInvoiceController extends Controller implements HasMiddleware
{
    use SalesFormOptions;

    public function __construct(private RecurringInvoiceService $service) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:invoices.view', only: ['index', 'show']),
            new Middleware('permission:invoices.create', except: ['index', 'show']),
        ];
    }

    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), ['all', 'active', 'paused', 'stopped', 'completed'], true) ? $request->query('status') : 'all';

        $profiles = RecurringInvoice::with('contact:id,display_name')
            ->withCount('invoices')
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByRaw("status = 'active' desc")
            ->orderBy('next_run_date')
            ->orderBy('profile_name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (RecurringInvoice $p) => [
                'id' => $p->id,
                'profile_name' => $p->profile_name,
                'customer' => $p->contact?->display_name,
                'frequency' => $p->frequencyLabel(),
                'next_run_date' => $p->next_run_date?->toDateString(),
                'last_run_date' => $p->last_run_date?->toDateString(),
                'status' => $p->status,
                'total' => $p->total,
                'invoices_count' => $p->invoices_count,
                'has_error' => $p->last_error !== null,
            ]);

        return Inertia::render('recurring-invoices/index', [
            'profiles' => $profiles,
            'filters' => ['status' => $status],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, $request->integer('customer') ?: null);
    }

    public function store(RecurringInvoiceRequest $request): RedirectResponse
    {
        $profile = $this->service->save(null, $request->user()->currentCompany, $request->user(), $request->profileData(), $request->lines());

        return to_route('recurring-invoices.show', $profile)
            ->with('success', "Recurring profile “{$profile->profile_name}” created. The first invoice is made on ".$profile->next_run_date->format('d M Y').'.');
    }

    public function show(RecurringInvoice $recurringInvoice): Response
    {
        $profile = $recurringInvoice->load(['contact:id,display_name,email', 'items', 'paymentTerm:id,name']);

        return Inertia::render('recurring-invoices/show', [
            'profile' => [
                ...$profile->only(['id', 'profile_name', 'status', 'after_create', 'total', 'occurrences', 'last_error', 'customer_notes', 'terms']),
                'customer' => $profile->contact?->only(['id', 'display_name', 'email']),
                'frequency' => $profile->frequencyLabel(),
                'start_date' => $profile->start_date->toDateString(),
                'end_date' => $profile->end_date?->toDateString(),
                'next_run_date' => $profile->next_run_date?->toDateString(),
                'last_run_date' => $profile->last_run_date?->toDateString(),
                'payment_term' => $profile->paymentTerm?->name,
                'items' => $profile->items->map->only(['id', 'name', 'quantity', 'rate', 'discount_percent', 'tax_preference']),
            ],
            'upcoming' => $profile->upcoming(),
            'afterCreate' => RecurringInvoice::AFTER_CREATE,
            'invoices' => $profile->invoices()->latest('invoice_date')->latest('id')->limit(50)
                ->get(['id', 'invoice_number', 'invoice_date', 'due_date', 'total', 'balance_due', 'status'])
                ->map(fn ($i) => $i->only(['id', 'invoice_number', 'invoice_date', 'due_date', 'total', 'balance_due', 'display_status'])),
        ]);
    }

    public function edit(RecurringInvoice $recurringInvoice): Response|RedirectResponse
    {
        if (in_array($recurringInvoice->status, [RecurringInvoice::STOPPED], true)) {
            return to_route('recurring-invoices.show', $recurringInvoice)->with('error', 'A stopped profile cannot be edited. Create a new one instead.');
        }

        return $this->form($recurringInvoice->load('items'), null);
    }

    public function update(RecurringInvoiceRequest $request, RecurringInvoice $recurringInvoice): RedirectResponse
    {
        if ($recurringInvoice->status === RecurringInvoice::STOPPED) {
            return to_route('recurring-invoices.show', $recurringInvoice)->with('error', 'A stopped profile cannot be edited.');
        }

        $this->service->save($recurringInvoice, $request->user()->currentCompany, $request->user(), $request->profileData(), $request->lines());

        return to_route('recurring-invoices.show', $recurringInvoice)->with('success', 'Recurring profile updated. Invoices already made are not changed.');
    }

    /** Pause, resume or stop. A resumed profile skips the dates it missed while paused. */
    public function status(Request $request, RecurringInvoice $recurringInvoice): RedirectResponse
    {
        $action = $request->validate(['action' => ['required', 'in:pause,resume,stop']])['action'];
        $profile = $recurringInvoice;

        if ($profile->status === RecurringInvoice::STOPPED || $profile->status === RecurringInvoice::COMPLETED) {
            return back()->with('error', 'This profile has ended.');
        }

        if ($action === 'pause') {
            $profile->update(['status' => RecurringInvoice::PAUSED]);
        } elseif ($action === 'stop') {
            $profile->update(['status' => RecurringInvoice::STOPPED, 'next_run_date' => null]);
        } else {
            // Move past any dates missed while paused, so resuming does not back-date invoices.
            $n = $profile->occurrences;
            while (($date = $profile->scheduleDate($n)) && $date->lt(today())) {
                $n++;
            }
            $profile->update([
                'status' => $date ? RecurringInvoice::ACTIVE : RecurringInvoice::COMPLETED,
                'occurrences' => $n,
                'next_run_date' => $date?->toDateString(),
            ]);
        }

        $messages = ['pause' => 'paused', 'resume' => 'resumed', 'stop' => 'stopped'];

        return back()->with('success', "Recurring profile {$messages[$action]}.");
    }

    public function destroy(RecurringInvoice $recurringInvoice): RedirectResponse
    {
        if ($recurringInvoice->invoices()->exists()) {
            return back()->with('error', 'This profile has made invoices, so it is kept for the record. Stop it instead.');
        }

        $recurringInvoice->delete();

        return to_route('recurring-invoices.index')->with('success', "Recurring profile “{$recurringInvoice->profile_name}” deleted.");
    }

    private function form(?RecurringInvoice $profile, ?int $customerId): Response
    {
        return Inertia::render('recurring-invoices/form', [
            'profile' => $profile ? [
                ...$profile->only(['id', 'profile_name', 'contact_id', 'repeat_every', 'repeat_unit', 'after_create', 'payment_term_id', 'place_of_supply_id', 'customer_notes', 'terms', 'occurrences']),
                'start_date' => $profile->start_date->toDateString(),
                'end_date' => $profile->end_date?->toDateString(),
                'items' => $profile->items,
            ] : null,
            'units' => RecurringInvoice::UNITS,
            'afterCreate' => RecurringInvoice::AFTER_CREATE,
            'preselectedCustomerId' => $customerId,
        ] + $this->salesFormOptions($profile?->contact_id));
    }
}
