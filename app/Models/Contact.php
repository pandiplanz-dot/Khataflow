<?php

namespace App\Models;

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
    use BelongsToCompany, HasFactory, SoftDeletes;

    public const CUSTOMER = 'customer';

    public const VENDOR = 'vendor';

    public const TYPES = [self::CUSTOMER, self::VENDOR];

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

    /**
     * Whether supplies to/from this contact are inter-state (IGST) for the given company.
     * Overseas contacts are always inter-state; no place of supply means we cannot tell yet.
     */
    public function isInterState(Company $company): ?bool
    {
        if ($this->gst_treatment === 'overseas') {
            return true;
        }

        return $this->place_of_supply_id ? $this->place_of_supply_id !== $company->state_id : null;
    }
}
