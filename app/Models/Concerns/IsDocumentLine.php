<?php

namespace App\Models\Concerns;

use App\Models\Item;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A priced line on a document (invoice, bill, estimate, credit note). Item details are copied
 * onto the line when it is saved, so later changes to the item never alter old documents.
 */
trait IsDocumentLine
{
    public function initializeIsDocumentLine(): void
    {
        $this->mergeFillable([
            'item_id', 'position', 'name', 'description', 'hsn_sac', 'unit',
            'quantity', 'rate', 'discount_percent', 'tax_preference', 'tax_rate',
            'taxable_amount', 'cgst_amount', 'sgst_amount', 'igst_amount',
        ]);

        $this->mergeCasts([
            'item_id' => 'integer',
            'quantity' => 'decimal:3',
            'rate' => 'decimal:2',
            'discount_percent' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'taxable_amount' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
        ]);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }
}
