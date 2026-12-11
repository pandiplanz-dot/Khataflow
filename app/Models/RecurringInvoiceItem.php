<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecurringInvoiceItem extends Model
{
    protected $fillable = ['item_id', 'position', 'name', 'description', 'hsn_sac', 'quantity', 'rate', 'discount_percent', 'tax_preference', 'tax_rate_id'];

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'tax_rate_id' => 'integer',
            'quantity' => 'decimal:3',
            'rate' => 'decimal:2',
            'discount_percent' => 'decimal:2',
        ];
    }
}
