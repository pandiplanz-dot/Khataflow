<?php

namespace App\Models\Concerns;

use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Multi-company data isolation.
 *
 * While a user is signed in, every query on the model is limited to their active
 * company and new records are stamped with it. So route model binding returns 404
 * for another company's records, and controllers cannot forget the filter.
 * Console commands and queued jobs (no signed-in user) see all companies.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query) {
            if ($companyId = static::currentCompanyId()) {
                $query->where($query->getModel()->qualifyColumn('company_id'), $companyId);
            }
        });

        static::creating(function ($model) {
            if (! $model->company_id && $companyId = static::currentCompanyId()) {
                $model->company_id = $companyId;
            }
        });
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected static function currentCompanyId(): ?int
    {
        $id = Auth::user()?->current_company_id;

        return $id ? (int) $id : null;
    }
}
