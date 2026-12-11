<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMode extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'account_id'];

    protected function casts(): array
    {
        return ['account_id' => 'integer'];
    }

    protected static function booted(): void
    {
        // Money received or paid by this mode goes through Cash in hand for "Cash", otherwise the bank.
        static::creating(function (self $mode) {
            $mode->account_id ??= self::defaultAccountFor($mode->company_id, $mode->name);
        });
    }

    public static function defaultAccountFor(int $companyId, string $name): int
    {
        return Account::idFor($companyId, strcasecmp(trim($name), 'Cash') === 0 ? 'cash' : 'bank');
    }

    /** The cash or bank account this mode's money moves through. */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function vendorPayments(): HasMany
    {
        return $this->hasMany(VendorPayment::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
