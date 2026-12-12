<?php

namespace App\Http\Controllers\Contacts;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Services\CustomerPortal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/** Staff side: turn a customer's portal on or off, or replace its link. */
class CustomerPortalController extends Controller implements HasMiddleware
{
    public function __construct(private CustomerPortal $portal) {}

    public static function middleware(): array
    {
        return [new Middleware('permission:customers.edit')];
    }

    public function store(Contact $contact): RedirectResponse
    {
        abort_unless($contact->type === Contact::CUSTOMER, 404);
        $renewed = $contact->portalEnabled();
        $this->portal->enable($contact);

        return back()->with('success', $renewed
            ? 'A new portal link was made. The old link no longer works.'
            : "Portal turned on for {$contact->display_name}. Copy the link and share it with them.");
    }

    public function destroy(Contact $contact): RedirectResponse
    {
        abort_unless($contact->type === Contact::CUSTOMER, 404);
        $this->portal->disable($contact);

        return back()->with('success', "Portal turned off for {$contact->display_name}. The link no longer works.");
    }
}
