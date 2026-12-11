<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\ExpenseCategory;
use App\Models\PaymentMode;
use App\Models\PaymentTerm;
use App\Models\ReminderRule;
use App\Models\TaxRate;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class CompanyService
{
    /**
     * Create a company, make the user its owner with the Admin role and switch them to it.
     */
    public function createForOwner(User $owner, array $data, ?UploadedFile $logo = null): Company
    {
        $audit = app(AuditLog::class);

        // The default lists are not logged one by one; a single "created" entry is written instead.
        $company = $audit->withoutLogging(fn () => DB::transaction(function () use ($owner, $data, $logo) {
            $company = Company::create($data);

            if ($logo) {
                $company->update(['logo_path' => $this->storeLogo($logo)]);
            }

            $company->users()->attach($owner->id, ['is_owner' => true]);
            $this->createDefaultRoles($company);
            $this->createDefaultAccounts($company);
            $this->createDefaultPaymentTerms($company);
            $this->createDefaultTaxRates($company);
            $this->createDefaultUnits($company);
            $this->createDefaultSeries($company);
            $this->createDefaultPaymentModes($company);
            $this->createDefaultExpenseCategories($company);
            $this->createDefaultReminderRules($company);

            $owner->switchCompany($company);
            $owner->assignRole(config('khataflow.admin_role'));

            return $company;
        }));

        $audit->custom($company->id, 'company', $company->id, $company->name, 'created');

        return $company;
    }

    public function update(Company $company, array $data, ?UploadedFile $logo = null, bool $removeLogo = false): Company
    {
        if ($logo || $removeLogo) {
            $this->deleteLogo($company);
            $data['logo_path'] = $logo ? $this->storeLogo($logo) : null;
        }

        $company->update($data);

        return $company;
    }

    /**
     * The roles every new company starts with. Admin always has every permission;
     * the others come from config/khataflow.php and can be edited by the company.
     */
    public function createDefaultRoles(Company $company): void
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($company->id);

        try {
            $admin = Role::create(['name' => config('khataflow.admin_role'), 'guard_name' => 'web', 'company_id' => $company->id]);
            $admin->syncPermissions(Permission::all());

            foreach (config('khataflow.default_roles') as $name => $permissions) {
                Role::create(['name' => $name, 'guard_name' => 'web', 'company_id' => $company->id])
                    ->syncPermissions($permissions);
            }
        } finally {
            setPermissionsTeamId($previousTeam);
        }
    }

    public function createDefaultReminderRules(Company $company): void
    {
        foreach (config('khataflow.default_reminder_rules') as $days => [$subject, $body]) {
            ReminderRule::withoutGlobalScope('company')->firstOrCreate(
                ['company_id' => $company->id, 'days' => $days],
                ['subject' => $subject, 'body' => $body, 'is_active' => false],
            );
        }
    }

    public function createDefaultPaymentTerms(Company $company): void
    {
        foreach (config('khataflow.default_payment_terms') as $name => $days) {
            PaymentTerm::create([
                'company_id' => $company->id,
                'name' => $name,
                'days' => $days,
                'is_default' => $name === config('khataflow.default_payment_term'),
            ]);
        }
    }

    public function createDefaultTaxRates(Company $company): void
    {
        foreach (config('khataflow.default_tax_rates') as $name => $rate) {
            TaxRate::create([
                'company_id' => $company->id,
                'name' => $name,
                'rate' => $rate,
                'is_default' => $name === config('khataflow.default_tax_rate'),
            ]);
        }
    }

    public function createDefaultUnits(Company $company): void
    {
        foreach (config('khataflow.default_units') as $name => $uqc) {
            Unit::create(['company_id' => $company->id, 'name' => $name, 'uqc' => $uqc]);
        }
    }

    public function createDefaultSeries(Company $company): void
    {
        foreach (config('khataflow.document_series') as $type => $settings) {
            // firstOrCreate: safe to re-run when a new document type is added for existing companies.
            DocumentSeries::withoutGlobalScope('company')->firstOrCreate(['company_id' => $company->id, 'type' => $type], $settings);
        }
    }

    public function createDefaultPaymentModes(Company $company): void
    {
        foreach (config('khataflow.default_payment_modes') as $name) {
            PaymentMode::create(['company_id' => $company->id, 'name' => $name]);
        }
    }

    private function storeLogo(UploadedFile $logo): string
    {
        return $logo->store('logos', 'public');
    }

    private function deleteLogo(Company $company): void
    {
        if ($company->logo_path) {
            Storage::disk('public')->delete($company->logo_path);
        }
    }

    /**
     * The starting chart of accounts. Safe to run again: existing accounts are kept, and
     * payment modes or expense categories without an account are linked to one.
     */
    public function createDefaultAccounts(Company $company): void
    {
        foreach (config('khataflow.default_accounts') as [$code, $name, $type, $subType, $systemKey]) {
            $exists = Account::ofCompany($company->id)
                ->where(fn ($q) => $systemKey ? $q->where('system_key', $systemKey) : $q->where('name', $name))
                ->exists();
            if (! $exists) {
                Account::create([
                    'company_id' => $company->id, 'code' => $code, 'name' => $name,
                    'type' => $type, 'sub_type' => $subType, 'system_key' => $systemKey,
                ]);
            }
        }

        foreach (PaymentMode::withoutGlobalScope('company')->where('company_id', $company->id)->whereNull('account_id')->get() as $mode) {
            $mode->update(['account_id' => PaymentMode::defaultAccountFor($company->id, $mode->name)]);
        }
        foreach (ExpenseCategory::withoutGlobalScope('company')->where('company_id', $company->id)->whereNull('account_id')->get() as $category) {
            $category->update(['account_id' => ExpenseCategory::accountFor($company->id, $category->name)]);
        }
    }

    public function createDefaultExpenseCategories(Company $company): void
    {
        foreach (config('khataflow.default_expense_categories') as $name) {
            ExpenseCategory::withoutGlobalScope('company')->firstOrCreate(['company_id' => $company->id, 'name' => $name]);
        }
    }
}
