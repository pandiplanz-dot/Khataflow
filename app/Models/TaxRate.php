<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A GST rate of the company (e.g. "GST 18%"). Intra-state it splits into equal CGST and SGST,
 * inter-state it is charged as IGST.
 */
class TaxRate extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'rate', 'is_default'];

    protected function casts(): array
    {
        return [
            'rate' => 'decimal:2',
            'is_default' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
