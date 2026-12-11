<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One account in a company's chart of accounts.
 */
class Account extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = [
        'company_id', 'code', 'name', 'type', 'sub_type', 'system_key', 'description', 'is_active',
        'bank_name', 'bank_account_number', 'bank_ifsc',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** Assets and expenses grow with debits; liabilities, equity and income with credits. */
    public function isDebitNormal(): bool
    {
        return self::debitNormal($this->type);
    }

    public static function debitNormal(string $type): bool
    {
        return config("khataflow.account_types.{$type}.normal") === 'debit';
    }

    public function isSystem(): bool
    {
        return $this->system_key !== null;
    }

    public function scopeOfCompany(Builder $query, int $companyId): Builder
    {
        return $query->withoutGlobalScope('company')->where('company_id', $companyId);
    }

    /** The id of a company's system account, e.g. "receivable" or "output_cgst". */
    public static function idFor(int $companyId, string $systemKey): int
    {
        return (int) (self::ofCompany($companyId)->where('system_key', $systemKey)->value('id')
            ?: throw new \RuntimeException("Company {$companyId} has no \"{$systemKey}\" account."));
    }

    /** Next free code in a numeric range, e.g. 6000–6999 for expense category accounts. */
    public static function nextCode(int $companyId, int $from, int $to, int $step = 10): string
    {
        $max = self::ofCompany($companyId)->whereBetween('code', [(string) $from, (string) $to])->get('code')
            ->map(fn ($a) => (int) $a->code)->filter(fn ($c) => $c >= $from && $c <= $to)->max();

        return (string) ($max === null ? $from : min($max + $step, $to));
    }
}
