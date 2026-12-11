<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Units of measure of the current company. Queries are company-scoped by the model.
 */
class UnitController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('organization/units', [
            'units' => Unit::withCount('items')->orderBy('name')->get(),
            'uqcs' => config('khataflow.uqc'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $unit = Unit::create($this->validated($request));

        return back()->with('success', "Unit \"{$unit->name}\" added.");
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $unit->update($this->validated($request, $unit));

        return back()->with('success', "Unit \"{$unit->name}\" updated.");
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        if ($unit->items()->exists()) {
            return back()->with('error', "\"{$unit->name}\" is used by items. Change their unit first.");
        }

        $unit->delete();

        return back()->with('success', "Unit \"{$unit->name}\" deleted.");
    }

    private function validated(Request $request, ?Unit $unit = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:30', Rule::unique('units')->where('company_id', $request->user()->current_company_id)->ignore($unit?->id)],
            'uqc' => ['required', Rule::in(array_keys(config('khataflow.uqc')))],
        ], [
            'name.unique' => 'A unit with this name already exists.',
            'uqc.in' => 'Choose a GST unit code from the list.',
        ]);
    }
}
