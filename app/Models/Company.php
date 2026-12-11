<?php

namespace App\Models;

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
    use HasFactory;

    protected $fillable = [
        'name', 'legal_name', 'gstin', 'pan', 'email', 'phone', 'website',
        'address_line1', 'address_line2', 'city', 'state_id', 'pincode', 'country',
        'logo_path', 'currency', 'fy_start_month',
    ];

    protected $appends = ['logo_url'];

    protected function casts(): array
    {
        return [
            'state_id' => 'integer',
            'fy_start_month' => 'integer',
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

    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn () => $this->logo_path ? Storage::disk('public')->url($this->logo_path) : null);
    }
}
