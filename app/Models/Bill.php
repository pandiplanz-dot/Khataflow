<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A vendor's invoice to the company: money the company owes.
 */
class Bill extends Model
{
    use Auditable, BelongsToCompany;

    public const OPEN = 'open';

    public const PARTIALLY_PAID = 'partially_paid';

    public const PAID = 'paid';

    /** Statuses that still have money to pay. */
    public const UNPAID = [self::OPEN, self::PARTIALLY_PAID];

    /** Vendors that can charge GST on their bill. Others (unregistered, composition, overseas) cannot. */
    public const TAX_CHARGING_TREATMENTS = ['registered', 'sez'];

    protected $fillable = [
        'contact_id', 'bill_number', 'reference', 'bill_date', 'due_date', 'payment_term_id',
        'source_of_supply_id', 'is_inter_state', 'charges_tax', 'status',
        'vendor_name', 'vendor_gstin', 'vendor_gst_treatment', 'billing_address',
        'subtotal', 'cgst_total', 'sgst_total', 'igst_total', 'round_off', 'total', 'amount_paid', 'balance_due',
        'notes', 'attachment_path', 'attachment_name', 'created_by',
    ];

    protected $hidden = ['attachment_path'];

    protected $appends = ['display_status'];

    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'bill_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'payment_term_id' => 'integer',
            'source_of_supply_id' => 'integer',
            'is_inter_state' => 'boolean',
            'charges_tax' => 'boolean',
            'subtotal' => 'decimal:2',
            'cgst_total' => 'decimal:2',
            'sgst_total' => 'decimal:2',
            'igst_total' => 'decimal:2',
            'round_off' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance_due' => 'decimal:2',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(BillItem::class)->orderBy('position');
    }

    public function sourceOfSupply(): BelongsTo
    {
        return $this->belongsTo(State::class, 'source_of_supply_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(VendorPaymentAllocation::class);
    }

    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->whereIn('status', self::UNPAID);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->unpaid()->whereDate('due_date', '<', today());
    }

    protected function displayStatus(): Attribute
    {
        return Attribute::get(fn () => in_array($this->status, self::UNPAID, true) && $this->due_date?->lt(today())
            ? 'overdue'
            : $this->status);
    }

    /** Bills can be changed or deleted until a payment is made against them. */
    public function isEditable(): bool
    {
        return (float) $this->amount_paid === 0.0;
    }

    /** Recalculate amount paid, balance and status from the payments made against this bill. */
    public function refreshPaymentStatus(): void
    {
        $paidPaise = (int) round(((float) $this->allocations()->sum('amount')) * 100);
        $totalPaise = (int) round(((float) $this->total) * 100);

        $this->amount_paid = number_format($paidPaise / 100, 2, '.', '');
        $this->balance_due = number_format(max($totalPaise - $paidPaise, 0) / 100, 2, '.', '');
        $this->status = match (true) {
            $paidPaise > 0 && $paidPaise >= $totalPaise => self::PAID,
            $paidPaise > 0 => self::PARTIALLY_PAID,
            default => self::OPEN,
        };
        $this->save();
    }
}
