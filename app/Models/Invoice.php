<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use Auditable, BelongsToCompany, HasFactory;

    protected $auditExclude = ['recurring_invoice_id'];

    public const DRAFT = 'draft';

    public const SENT = 'sent';

    public const PARTIALLY_PAID = 'partially_paid';

    public const PAID = 'paid';

    public const VOID = 'void';

    /** Statuses that still have money to collect. */
    public const UNPAID = [self::SENT, self::PARTIALLY_PAID];

    protected $fillable = [
        'recurring_invoice_id', 'contact_id', 'invoice_number', 'invoice_date', 'due_date', 'payment_term_id',
        'place_of_supply_id', 'is_inter_state', 'charges_tax', 'status',
        'customer_name', 'customer_gstin', 'customer_gst_treatment', 'billing_address', 'shipping_address',
        'subtotal', 'cgst_total', 'sgst_total', 'igst_total', 'round_off', 'total', 'amount_paid', 'credits_applied', 'balance_due',
        'customer_notes', 'terms', 'sent_at', 'voided_at', 'created_by',
    ];

    protected $appends = ['display_status'];

    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'invoice_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'payment_term_id' => 'integer',
            'place_of_supply_id' => 'integer',
            'is_inter_state' => 'boolean',
            'charges_tax' => 'boolean',
            'subtotal' => 'decimal:2',
            'cgst_total' => 'decimal:2',
            'sgst_total' => 'decimal:2',
            'igst_total' => 'decimal:2',
            'round_off' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'credits_applied' => 'decimal:2',
            'balance_due' => 'decimal:2',
            'sent_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('position');
    }

    public function placeOfSupply(): BelongsTo
    {
        return $this->belongsTo(State::class, 'place_of_supply_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /** The estimate this invoice was converted from, if any. */
    public function estimate(): HasOne
    {
        return $this->hasOne(Estimate::class);
    }

    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->whereIn('status', self::UNPAID);
    }

    public function scopeOverdue(Builder $query): Builder
    {
        return $query->unpaid()->whereDate('due_date', '<', today());
    }

    /** Status shown to people: an unpaid invoice past its due date is "overdue". */
    protected function displayStatus(): Attribute
    {
        return Attribute::get(fn () => in_array($this->status, self::UNPAID, true) && $this->due_date?->lt(today())
            ? 'overdue'
            : $this->status);
    }

    /** Invoices can be changed until money is received or credited against them, or they are voided. */
    public function isEditable(): bool
    {
        return ! in_array($this->status, [self::PAID, self::VOID], true)
            && (float) $this->amount_paid === 0.0
            && (float) $this->credits_applied === 0.0;
    }

    /**
     * Recalculate amount paid, credits, balance and status from the payments and credit notes
     * applied to this invoice. Settled in full (by payments, credits or both) means paid.
     */
    public function refreshPaymentStatus(): void
    {
        if ($this->status === self::VOID) {
            return;
        }

        $paidPaise = (int) round(((float) $this->allocations()->sum('amount')) * 100);
        $creditPaise = (int) round(((float) $this->creditNotes()->sum('total')) * 100);
        $settledPaise = $paidPaise + $creditPaise;
        $totalPaise = (int) round(((float) $this->total) * 100);

        $this->amount_paid = number_format($paidPaise / 100, 2, '.', '');
        $this->credits_applied = number_format($creditPaise / 100, 2, '.', '');
        $this->balance_due = number_format(max($totalPaise - $settledPaise, 0) / 100, 2, '.', '');
        $this->status = match (true) {
            $settledPaise > 0 && $settledPaise >= $totalPaise => self::PAID,
            $settledPaise > 0 => self::PARTIALLY_PAID,
            in_array($this->status, [self::PAID, self::PARTIALLY_PAID], true) => self::SENT,
            default => $this->status,
        };
        $this->save();
    }

    public function recurringInvoice(): BelongsTo
    {
        return $this->belongsTo(RecurringInvoice::class);
    }
}
