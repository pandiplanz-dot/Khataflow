<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A unit of measure (Nos, Kg, Hour...). "uqc" is the GST Unit Quantity Code reported in returns.
 */
class Unit extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'uqc'];

    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }
}
