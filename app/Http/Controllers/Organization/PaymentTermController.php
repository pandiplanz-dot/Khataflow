<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\PaymentTerm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Payment terms (Net 15, Net 30, ...) of the current company. Queries are company-scoped by the model.
 */
class PaymentTermController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('organization/payment-terms', [
            'terms' => PaymentTerm::withCount('contacts')->orderBy('days')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($data) {
            $term = PaymentTerm::create($data);
            $this->keepSingleDefault($term);
        });

        return back()->with('success', "Payment term \"{$data['name']}\" added.");
    }

    public function update(Request $request, PaymentTerm $paymentTerm): RedirectResponse
    {
        $data = $this->validated($request, $paymentTerm);

        DB::transaction(function () use ($paymentTerm, $data) {
            $paymentTerm->update($data);
            $this->keepSingleDefault($paymentTerm);
        });

        return back()->with('success', "Payment term \"{$paymentTerm->name}\" updated.");
    }

    public function destroy(PaymentTerm $paymentTerm): RedirectResponse
    {
        if ($paymentTerm->contacts()->exists()) {
            return back()->with('error', "\"{$paymentTerm->name}\" is used by customers or vendors. Change their payment term first.");
        }

        $paymentTerm->delete();

        return back()->with('success', "Payment term \"{$paymentTerm->name}\" deleted.");
    }

    private function validated(Request $request, ?PaymentTerm $term = null): array
    {
        $companyId = $request->user()->current_company_id;

        return $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('payment_terms')->where('company_id', $companyId)->ignore($term?->id)],
            'days' => ['required', 'integer', 'between:0,365'],
            'is_default' => ['boolean'],
        ], ['name.unique' => 'A payment term with this name already exists.']);
    }

    /** Only one term per company can be the default. */
    private function keepSingleDefault(PaymentTerm $term): void
    {
        if ($term->is_default) {
            PaymentTerm::whereKeyNot($term->id)->where('is_default', true)->update(['is_default' => false]);
        }
    }
}
