<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonInterface;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use Auditable, HasFactory;

    protected $fillable = [
        'name', 'legal_name', 'gstin', 'pan', 'email', 'phone', 'website',
        'address_line1', 'address_line2', 'city', 'state_id', 'pincode', 'country',
        'logo_path', 'currency', 'fy_start_month',
        'round_off_total', 'invoice_terms', 'invoice_notes',
        'bank_name', 'bank_account_name', 'bank_account_number', 'bank_ifsc', 'upi_id',
    ];

    protected $appends = ['logo_url'];

    protected function casts(): array
    {
        return [
            'state_id' => 'integer',
            'fy_start_month' => 'integer',
            'round_off_total' => 'boolean',
        ];
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('is_owner')->withTimestamps();
    }

    public function owner(): ?User
    {
        return $this->users()->wherePivot('is_owner', true)->first();
    }

    /** A company without a GSTIN is not registered under GST: it issues bills of supply and charges no GST. */
    public function chargesTax(): bool
    {
        return filled($this->gstin);
    }

    /**
     * Financial year a date falls in: "2026-27" for an April–March year, or "2026" when
     * the year starts in January.
     */
    public function financialYear(CarbonInterface $date): string
    {
        $start = $this->fy_start_month ?: 4;
        $year = $date->month >= $start ? $date->year : $date->year - 1;

        return $start === 1 ? (string) $year : $year.'-'.substr((string) ($year + 1), -2);
    }

    /** One-line-per-part postal address, used on invoices. */
    public function addressLines(): array
    {
        return array_values(array_filter([
            $this->address_line1,
            $this->address_line2,
            trim($this->city.' '.$this->pincode),
            $this->state?->name,
        ]));
    }

    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null);
    }
}
