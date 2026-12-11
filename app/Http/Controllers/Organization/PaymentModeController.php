<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\PaymentMode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentModeController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('organization/payment-modes', [
            'modes' => PaymentMode::withCount(['payments', 'vendorPayments', 'expenses'])->orderBy('id')->get()
                ->map(fn (PaymentMode $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'payments_count' => $m->payments_count + $m->vendor_payments_count + $m->expenses_count,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $mode = PaymentMode::create($this->validated($request));

        return back()->with('success', "Payment mode \"{$mode->name}\" added.");
    }

    public function update(Request $request, PaymentMode $paymentMode): RedirectResponse
    {
        $paymentMode->update($this->validated($request, $paymentMode));

        return back()->with('success', "Payment mode \"{$paymentMode->name}\" updated.");
    }

    public function destroy(PaymentMode $paymentMode): RedirectResponse
    {
        if ($paymentMode->payments()->exists() || $paymentMode->vendorPayments()->exists() || $paymentMode->expenses()->exists()) {
            return back()->with('error', "\"{$paymentMode->name}\" is used by recorded payments or expenses and cannot be deleted.");
        }

        $paymentMode->delete();

        return back()->with('success', "Payment mode \"{$paymentMode->name}\" deleted.");
    }

    private function validated(Request $request, ?PaymentMode $mode = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('payment_modes')->where('company_id', $request->user()->current_company_id)->ignore($mode?->id)],
        ], ['name.unique' => 'A payment mode with this name already exists.']);
    }
}
