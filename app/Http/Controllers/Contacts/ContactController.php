<?php

namespace App\Http\Controllers\Contacts;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Organization\CompanySetupController;
use App\Http\Requests\ContactRequest;
use App\Models\Contact;
use App\Models\PaymentTerm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Shared logic for customers and vendors. Subclasses only say which type they handle.
 * Contacts are company-scoped by the model, so another company's contact is a 404.
 */
abstract class ContactController extends Controller implements HasMiddleware
{
    /** Contact::CUSTOMER or Contact::VENDOR */
    abstract protected static function type(): string;

    /** "customers" / "vendors": route-name and permission prefix. */
    protected static function plural(): string
    {
        return static::type().'s';
    }

    public static function middleware(): array
    {
        $p = static::plural();

        return [
            new Middleware("permission:{$p}.view", only: ['index']),
            new Middleware("permission:{$p}.create", only: ['create', 'store']),
            new Middleware("permission:{$p}.edit", only: ['edit', 'update', 'updateStatus']),
            new Middleware("permission:{$p}.delete", only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['active', 'inactive', 'all'], true) ? $request->query('status') : 'active';

        $contacts = Contact::ofType(static::type())
            ->with(['placeOfSupply:id,name,gst_code', 'paymentTerm:id,name'])
            ->when($status !== 'all', fn ($q) => $q->where('is_active', $status === 'active'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('display_name', 'like', "%{$search}%")
                ->orWhere('company_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('gstin', 'like', "%{$search}%")))
            ->orderBy('display_name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Contact $c) => [
                'id' => $c->id,
                'display_name' => $c->display_name,
                'company_name' => $c->company_name,
                'email' => $c->email,
                'phone' => $c->phone,
                'gstin' => $c->gstin,
                'gst_treatment' => $c->gst_treatment,
                'place_of_supply' => $c->placeOfSupply?->name,
                'payment_term' => $c->paymentTerm?->name,
                'is_active' => $c->is_active,
            ]);

        return Inertia::render('contacts/index', [
            'type' => static::type(),
            'contacts' => $contacts,
            'filters' => ['search' => $search, 'status' => $status],
            'gstTreatments' => $this->treatmentLabels(),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(ContactRequest $request): RedirectResponse
    {
        $contact = Contact::create($request->contactData() + ['type' => static::type()]);

        return to_route(static::plural().'.index')->with('success', ucfirst(static::type())." \"{$contact->display_name}\" created.");
    }

    public function edit(Contact $contact): Response
    {
        $this->ensureType($contact);

        return $this->form($contact);
    }

    public function update(ContactRequest $request, Contact $contact): RedirectResponse
    {
        $this->ensureType($contact);
        $contact->update($request->contactData());

        return to_route(static::plural().'.index')->with('success', ucfirst(static::type())." \"{$contact->display_name}\" updated.");
    }

    public function updateStatus(Contact $contact): RedirectResponse
    {
        $this->ensureType($contact);
        $contact->update(['is_active' => ! $contact->is_active]);

        $state = $contact->is_active ? 'active' : 'inactive';

        return back()->with('success', "\"{$contact->display_name}\" marked {$state}.");
    }

    public function destroy(Contact $contact): RedirectResponse
    {
        $this->ensureType($contact);
        // Soft delete: invoices and bills added in later modules keep pointing at the contact.
        $contact->delete();

        return back()->with('success', ucfirst(static::type())." \"{$contact->display_name}\" deleted.");
    }

    private function form(?Contact $contact): Response
    {
        $defaultTerm = PaymentTerm::where('is_default', true)->value('id');

        return Inertia::render('contacts/form', [
            'type' => static::type(),
            'contact' => $contact,
            'states' => CompanySetupController::stateOptions(),
            'paymentTerms' => PaymentTerm::orderBy('days')->get(['id', 'name', 'days']),
            'defaultPaymentTermId' => $defaultTerm,
            'gstTreatments' => config('khataflow.gst_treatments'),
            'portal' => $contact && static::type() === Contact::CUSTOMER ? [
                'url' => $contact->portalUrl(),
                'enabled_at' => $contact->portal_enabled_at?->toIso8601String(),
                'last_viewed_at' => $contact->portal_last_viewed_at?->toIso8601String(),
            ] : null,
        ]);
    }

    /** A customer id used on a vendors URL (or the reverse) is a 404. */
    private function ensureType(Contact $contact): void
    {
        abort_unless($contact->type === static::type(), 404);
    }

    private function treatmentLabels(): array
    {
        return collect(config('khataflow.gst_treatments'))->map(fn ($t) => $t['label'])->all();
    }
}
