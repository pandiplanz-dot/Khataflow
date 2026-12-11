<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A product (goods, with an HSN code) or a service (with a SAC code) the company sells or buys.
 */
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use Auditable, BelongsToCompany, HasFactory, SoftDeletes;

    public const GOODS = 'goods';

    public const SERVICE = 'service';

    protected $fillable = [
        'type', 'name', 'sku', 'unit_id', 'hsn_sac', 'tax_preference', 'tax_rate_id',
        'is_sellable', 'selling_price', 'sales_description',
        'is_purchasable', 'purchase_price', 'purchase_description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'tax_rate_id' => 'integer',
            'is_sellable' => 'boolean',
            'selling_price' => 'decimal:2',
            'is_purchasable' => 'boolean',
            'purchase_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function isTaxable(): bool
    {
        return $this->tax_preference === 'taxable';
    }
}
