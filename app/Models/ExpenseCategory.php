<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseCategory extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'account_id'];

    protected function casts(): array
    {
        return ['account_id' => 'integer'];
    }

    protected static function booted(): void
    {
        // Each category books its spending to an expense account of the same name,
        // created the first time it is needed.
        static::creating(function (self $category) {
            $category->account_id ??= self::accountFor($category->company_id, $category->name);
        });
    }

    public static function accountFor(int $companyId, string $name): int
    {
        $existing = Account::ofCompany($companyId)->where('name', $name)->where('type', 'expense')->value('id');

        return $existing ?? Account::create([
            'company_id' => $companyId,
            'code' => Account::nextCode($companyId, 6000, 6999),
            'name' => Account::ofCompany($companyId)->where('name', $name)->exists() ? "{$name} expense" : $name,
            'type' => 'expense',
            'sub_type' => 'expense',
        ])->id;
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
