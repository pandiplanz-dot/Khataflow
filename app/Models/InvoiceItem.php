<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of an invoice. Name, HSN/SAC, unit and tax rate are copied from the item when
 * the invoice is saved, so later changes to the item do not alter issued invoices.
 */
class InvoiceItem extends Model
{
    protected $fillable = [
        'item_id', 'position', 'name', 'description', 'hsn_sac', 'unit',
        'quantity', 'rate', 'discount_percent', 'tax_preference', 'tax_rate',
        'taxable_amount', 'cgst_amount', 'sgst_amount', 'igst_amount',
    ];

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'quantity' => 'decimal:3',
            'rate' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'taxable_amount' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }
}
