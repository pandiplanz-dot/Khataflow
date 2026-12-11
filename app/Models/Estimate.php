<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quote sent before the sale. Accepted estimates are converted into invoices.
 */
class Estimate extends Model
{
    use Auditable, BelongsToCompany;

    public const DRAFT = 'draft';

    public const SENT = 'sent';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const INVOICED = 'invoiced';

    protected $fillable = [
        'contact_id', 'estimate_number', 'reference', 'estimate_date', 'expiry_date',
        'place_of_supply_id', 'is_inter_state', 'charges_tax', 'status',
        'customer_name', 'customer_gstin', 'customer_gst_treatment', 'billing_address', 'shipping_address',
        'subtotal', 'cgst_total', 'sgst_total', 'igst_total', 'round_off', 'total',
        'customer_notes', 'terms', 'invoice_id', 'sent_at', 'created_by',
    ];

    protected $appends = ['display_status'];

    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'estimate_date' => 'date:Y-m-d',
            'expiry_date' => 'date:Y-m-d',
            'place_of_supply_id' => 'integer',
            'is_inter_state' => 'boolean',
            'charges_tax' => 'boolean',
            'subtotal' => 'decimal:2',
            'cgst_total' => 'decimal:2',
            'sgst_total' => 'decimal:2',
            'igst_total' => 'decimal:2',
            'round_off' => 'decimal:2',
            'total' => 'decimal:2',
            'invoice_id' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class)->orderBy('position');
    }

    public function placeOfSupply(): BelongsTo
    {
        return $this->belongsTo(State::class, 'place_of_supply_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** A draft or sent estimate past its expiry date is shown as "expired". */
    protected function displayStatus(): Attribute
    {
        return Attribute::get(fn () => in_array($this->status, [self::DRAFT, self::SENT], true) && $this->expiry_date?->lt(today())
            ? 'expired'
            : $this->status);
    }

    /** Once converted to an invoice, the estimate is a record and no longer changes. */
    public function isEditable(): bool
    {
        return $this->status !== self::INVOICED;
    }
}
