<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\DocumentSeries;
use App\Services\NumberSeries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Numbering, rounding, default notes/terms and bank details printed on invoices.
 */
class InvoiceSettingsController extends Controller
{
    public function edit(Request $request, NumberSeries $numbers): Response
    {
        $company = $request->user()->currentCompany;

        return Inertia::render('organization/invoice-settings', [
            'series' => DocumentSeries::orderBy('type')->get(['type', 'prefix', 'padding', 'reset_yearly'])->keyBy('type'),
            'nextNumbers' => [
                'invoice' => $numbers->preview($company, 'invoice', today()),
                'payment' => $numbers->preview($company, 'payment', today()),
            ],
            'financialYear' => $company->financialYear(today()),
            'settings' => $company->only(['round_off_total', 'invoice_terms', 'invoice_notes', 'bank_name', 'bank_account_name', 'bank_account_number', 'bank_ifsc', 'upi_id']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge([
            'bank_ifsc' => $request->filled('bank_ifsc') ? strtoupper(trim($request->input('bank_ifsc'))) : null,
        ]);

        $data = $request->validate([
            'series' => ['required', 'array'],
            'series.invoice.prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/_]*$/'],
            'series.invoice.padding' => ['required', 'integer', 'between:1,8'],
            'series.invoice.reset_yearly' => ['boolean'],
            'series.payment.prefix' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\/_]*$/'],
            'series.payment.padding' => ['required', 'integer', 'between:1,8'],
            'series.payment.reset_yearly' => ['boolean'],
            'round_off_total' => ['boolean'],
            'invoice_terms' => ['nullable', 'string', 'max:5000'],
            'invoice_notes' => ['nullable', 'string', 'max:2000'],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_name' => ['nullable', 'string', 'max:150'],
            'bank_account_number' => ['nullable', 'string', 'regex:/^\d{6,20}$/'],
            'bank_ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'upi_id' => ['nullable', 'string', 'max:100', 'regex:/^[\w.\-]{2,}@[A-Za-z]{2,}$/'],
        ], [
            'series.*.prefix.regex' => 'Use letters, digits, "-", "/" or "_" only.',
            'bank_account_number.regex' => 'Account number must be 6 to 20 digits.',
            'bank_ifsc.regex' => 'IFSC is 11 characters, e.g. HDFC0001234.',
            'upi_id.regex' => 'UPI ID looks like name@bank.',
        ]);

        DB::transaction(function () use ($request, $data) {
            foreach (['invoice', 'payment'] as $type) {
                DocumentSeries::where('type', $type)->update([
                    'prefix' => $data['series'][$type]['prefix'] ?? '',
                    'padding' => $data['series'][$type]['padding'],
                    'reset_yearly' => (bool) ($data['series'][$type]['reset_yearly'] ?? false),
                ]);
            }

            $request->user()->currentCompany->update(collect($data)->except('series')->all());
        });

        return back()->with('success', 'Invoice settings saved.');
    }
}
