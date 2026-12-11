<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRequest;
use App\Models\Company;
use App\Models\State;
use App\Services\CompanyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Creating a company: first-time onboarding after registration, or adding another company later.
 */
class CompanySetupController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('company/setup', [
            'states' => self::stateOptions(),
            'currencies' => config('khataflow.currencies'),
            'hasCompany' => $request->user()->companies()->exists(),
        ]);
    }

    public function store(CompanyRequest $request, CompanyService $service): RedirectResponse
    {
        $company = $service->createForOwner($request->user(), $request->companyData(), $request->file('logo'));

        return to_route('dashboard')->with('success', "{$company->name} is ready. You are its Admin.");
    }

    public function switch(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()->belongsToCompany($company), 403);

        $request->user()->switchCompany($company);

        return to_route('dashboard')->with('success', "Switched to {$company->name}.");
    }

    public static function stateOptions(): array
    {
        return State::active()->orderBy('name')->get(['id', 'name', 'gst_code'])->all();
    }
}
