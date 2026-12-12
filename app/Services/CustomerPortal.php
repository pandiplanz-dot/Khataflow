<?php

namespace App\Services;

use App\Models\Contact;
use Illuminate\Support\Str;

/**
 * Private portal links for customers. The link is the only credential, so it is long
 * (48 random characters), looked up by hash, and can be replaced or turned off at any time.
 */
class CustomerPortal
{
    public function __construct(private AuditLog $audit) {}

    /** Turn the portal on, or give it a new link (the old one stops working). */
    public function enable(Contact $contact): string
    {
        $token = Str::random(48);
        $renewed = $contact->portalEnabled();
        $contact->forceFill([
            'portal_token' => $token,
            'portal_token_hash' => self::hash($token),
            'portal_enabled_at' => $contact->portal_enabled_at ?? now(),
        ])->save();
        $this->audit->action($contact, $renewed ? 'portal link replaced' : 'portal turned on');

        return $token;
    }

    public function disable(Contact $contact): void
    {
        $contact->forceFill(['portal_token' => null, 'portal_token_hash' => null, 'portal_enabled_at' => null])->save();
        $this->audit->action($contact, 'portal turned off');
    }

    /** The customer a link belongs to, or null. Works without anyone signed in. */
    public function find(string $token): ?Contact
    {
        if (strlen($token) !== 48) {
            return null;
        }

        return Contact::withoutGlobalScope('company')
            ->where('portal_token_hash', self::hash($token))
            ->where('type', Contact::CUSTOMER)
            ->whereNotNull('portal_enabled_at')
            ->first();
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
