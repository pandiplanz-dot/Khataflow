<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reduces what a customer owes on one invoice: a return, a discount after the sale or a correction.
 * It is applied to that invoice in full when it is issued.
 */
class CreditNote extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = [
        'contact_id', 'invoice_id', 'credit_note_number', 'credit_note_date', 'reason',
        'place_of_supply_id', 'is_inter_state', 'charges_tax',
        'customer_name', 'customer_gstin', 'customer_gst_treatment', 'billing_address', 'shipping_address',
        'subtotal', 'cgst_total', 'sgst_total', 'igst_total', 'round_off', 'total',
        'customer_notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'invoice_id' => 'integer',
            'credit_note_date' => 'date:Y-m-d',
            'place_of_supply_id' => 'integer',
            'is_inter_state' => 'boolean',
            'charges_tax' => 'boolean',
            'subtotal' => 'decimal:2',
            'cgst_total' => 'decimal:2',
            'sgst_total' => 'decimal:2',
            'igst_total' => 'decimal:2',
            'round_off' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class)->orderBy('position');
    }

    public function placeOfSupply(): BelongsTo
    {
        return $this->belongsTo(State::class, 'place_of_supply_id');
    }
}
