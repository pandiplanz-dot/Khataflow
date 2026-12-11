<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money paid to a vendor, applied to one or more of their bills.
 */
class VendorPayment extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = [
        'contact_id', 'payment_number', 'payment_date', 'payment_mode_id', 'reference', 'amount', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'contact_id' => 'integer',
            'payment_date' => 'date:Y-m-d',
            'payment_mode_id' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function mode(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class, 'payment_mode_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(VendorPaymentAllocation::class);
    }
}
