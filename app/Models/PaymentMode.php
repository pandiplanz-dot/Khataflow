<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMode extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name'];

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
