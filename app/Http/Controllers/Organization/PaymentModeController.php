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
            'modes' => PaymentMode::withCount('payments')->orderBy('id')->get(),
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
        if ($paymentMode->payments()->exists()) {
            return back()->with('error', "\"{$paymentMode->name}\" is used by recorded payments and cannot be deleted.");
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
