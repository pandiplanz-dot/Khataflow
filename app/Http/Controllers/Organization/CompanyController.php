<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\CompanyRequest;
use App\Services\CompanyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('organization/company', [
            'company' => $request->user()->currentCompany,
            'states' => CompanySetupController::stateOptions(),
            'currencies' => config('khataflow.currencies'),
        ]);
    }

    public function update(CompanyRequest $request, CompanyService $service): RedirectResponse
    {
        $service->update(
            $request->user()->currentCompany,
            $request->companyData(),
            $request->file('logo'),
            $request->boolean('remove_logo'),
        );

        return back()->with('success', 'Company details saved.');
    }
}
