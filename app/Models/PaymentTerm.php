<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentTerm extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'days', 'is_default'];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'is_default' => 'boolean',
        ];
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }
}
