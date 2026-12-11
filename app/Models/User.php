<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'roles',
        'permissions',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class)->withPivot('is_owner')->withTimestamps();
    }

    public function currentCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'current_company_id');
    }

    public function belongsToCompany(Company|int $company): bool
    {
        $id = $company instanceof Company ? $company->id : $company;

        return $this->companies()->whereKey($id)->exists();
    }

    public function ownsCompany(Company|int $company): bool
    {
        $id = $company instanceof Company ? $company->id : $company;

        return $this->companies()->whereKey($id)->wherePivot('is_owner', true)->exists();
    }

    /**
     * Make the given company the active one and scope roles and permissions to it.
     */
    public function switchCompany(Company $company): void
    {
        $this->forceFill(['current_company_id' => $company->id])->save();
        $this->setRelation('currentCompany', $company);
        $this->usePermissionsOf($company);
    }

    /**
     * Point Spatie's team context at the company and clear cached role relations.
     */
    public function usePermissionsOf(Company|int $company): void
    {
        setPermissionsTeamId($company instanceof Company ? $company->id : $company);
        $this->unsetRelation('roles')->unsetRelation('permissions');
    }
}
