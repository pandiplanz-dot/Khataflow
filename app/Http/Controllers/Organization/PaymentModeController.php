<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\PaymentMode;
use App\Services\Ledger;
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
            'modes' => PaymentMode::with('account:id,name')->withCount(['payments', 'vendorPayments', 'expenses'])->orderBy('id')->get()
                ->map(fn (PaymentMode $m) => [
                    'id' => $m->id,
                    'name' => $m->name,
                    'account_id' => $m->account_id,
                    'account' => $m->account?->name,
                    'payments_count' => $m->payments_count + $m->vendor_payments_count + $m->expenses_count,
                ]),
            'accounts' => self::moneyAccounts(),
        ]);
    }

    /** Cash and bank accounts: where a payment mode's money can sit. */
    public static function moneyAccounts()
    {
        return Account::whereIn('sub_type', ['cash', 'bank'])->where('is_active', true)->orderBy('code')->get(['id', 'name']);
    }

    public function store(Request $request): RedirectResponse
    {
        $mode = PaymentMode::create($this->validated($request));

        return back()->with('success', "Payment mode \"{$mode->name}\" added.");
    }

    public function update(Request $request, PaymentMode $paymentMode, Ledger $ledger): RedirectResponse
    {
        $paymentMode->update($this->validated($request, $paymentMode));

        // Re-post what was recorded with this mode, so past entries move to the new account.
        if ($paymentMode->wasChanged('account_id')) {
            foreach ([$paymentMode->payments, $paymentMode->vendorPayments, $paymentMode->expenses] as $documents) {
                $documents->each(fn ($document) => $ledger->sync($document));
            }
        }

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
        $companyId = $request->user()->current_company_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('payment_modes')->where('company_id', $companyId)->ignore($mode?->id)],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('company_id', $companyId)->whereIn('sub_type', ['cash', 'bank'])],
        ], [
            'name.unique' => 'A payment mode with this name already exists.',
            'account_id.exists' => 'Choose a cash or bank account.',
        ]);

        // Left empty: new modes go to Cash in hand or the bank account; existing ones keep theirs.
        return array_filter($data, fn ($v) => $v !== null);
    }
}
