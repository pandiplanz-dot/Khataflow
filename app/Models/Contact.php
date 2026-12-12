<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A customer or a vendor of the company.
 */
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use Auditable, BelongsToCompany, HasFactory, SoftDeletes;

    public const CUSTOMER = 'customer';

    public const VENDOR = 'vendor';

    public const TYPES = [self::CUSTOMER, self::VENDOR];

    protected $hidden = ['portal_token', 'portal_token_hash'];

    /** Portal fields are not worth a line in the audit log; enabling it is logged separately. */
    protected $auditExclude = ['portal_token', 'portal_token_hash', 'portal_last_viewed_at'];

    protected $fillable = [
        'type', 'contact_type', 'display_name', 'company_name', 'contact_person', 'email', 'phone',
        'gst_treatment', 'gstin', 'pan', 'place_of_supply_id',
        'billing_address_line1', 'billing_address_line2', 'billing_city', 'billing_state_id', 'billing_pincode', 'billing_country',
        'shipping_address_line1', 'shipping_address_line2', 'shipping_city', 'shipping_state_id', 'shipping_pincode', 'shipping_country',
        'payment_term_id', 'opening_balance', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'portal_token' => 'encrypted',
            'portal_enabled_at' => 'datetime',
            'portal_last_viewed_at' => 'datetime',
            'place_of_supply_id' => 'integer',
            'billing_state_id' => 'integer',
            'shipping_state_id' => 'integer',
            'payment_term_id' => 'integer',
            'opening_balance' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type);
    }

    public function placeOfSupply(): BelongsTo
    {
        return $this->belongsTo(State::class, 'place_of_supply_id');
    }

    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /** "billing" or "shipping" address as text lines, for printing on documents. */
    public function addressText(string $kind): ?string
    {
        $state = $this->{"{$kind}_state_id"} ? State::find($this->{"{$kind}_state_id"})?->name : null;
        $lines = array_filter([
            $this->{"{$kind}_address_line1"},
            $this->{"{$kind}_address_line2"},
            trim($this->{"{$kind}_city"}.' '.$this->{"{$kind}_pincode"}),
            implode(', ', array_filter([$state, $this->{"{$kind}_country"} !== 'India' ? $this->{"{$kind}_country"} : null])),
        ]);

        return $lines ? implode("\n", $lines) : null;
    }

    /**
     * Whether supplies to/from this contact are inter-state (IGST) for the given company.
     * Overseas and SEZ supplies are always inter-state under the IGST Act; no place of supply
     * means we cannot tell yet.
     */
    public function isInterState(Company $company): ?bool
    {
        if (in_array($this->gst_treatment, ['overseas', 'sez'], true)) {
            return true;
        }

        return $this->place_of_supply_id ? $this->place_of_supply_id !== $company->state_id : null;
    }

    public function portalEnabled(): bool
    {
        return $this->portal_enabled_at !== null && $this->portal_token !== null;
    }

    public function portalUrl(): ?string
    {
        return $this->portalEnabled() ? route('portal.show', $this->portal_token) : null;
    }
}
