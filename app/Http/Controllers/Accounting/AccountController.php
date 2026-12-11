<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Accounting\Concerns\ReportPeriod;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\PaymentMode;
use App\Services\Ledger;
use App\Services\Reports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The chart of accounts, and each account's ledger.
 */
class AccountController extends Controller implements HasMiddleware
{
    use ReportPeriod;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounts.view', only: ['index', 'show']),
            new Middleware('permission:accounts.manage', only: ['store', 'update', 'destroy']),
        ];
    }

    public function index(Request $request, Reports $reports): Response
    {
        $company = $request->user()->currentCompany;
        $moves = $reports->movements($company, null, today());
        $used = Account::query()->whereHas('lines')->pluck('id')->flip();

        $accounts = Account::orderBy('code')->orderBy('name')->get()->map(function (Account $a) use ($moves, $used) {
            [$debit, $credit] = $moves[$a->id] ?? [0, 0];

            return $a->only(['id', 'code', 'name', 'type', 'sub_type', 'system_key', 'description', 'is_active']) + [
                'balance' => Ledger::rupees($a->isDebitNormal() ? $debit - $credit : $credit - $debit),
                'deletable' => ! $a->isSystem() && ! isset($used[$a->id]),
            ];
        });

        return Inertia::render('accounting/accounts', [
            'accounts' => $accounts,
            'types' => config('khataflow.account_types'),
        ]);
    }

    public function show(Request $request, Account $account, Reports $reports): Response
    {
        [$from, $to, $preset] = $this->period($request);

        return Inertia::render('accounting/account-ledger', [
            'account' => $account->only(['id', 'code', 'name', 'type', 'sub_type', 'description']) + [
                'type_label' => config("khataflow.account_types.{$account->type}.label"),
                'sub_type_label' => config("khataflow.account_types.{$account->type}.sub_types.{$account->sub_type}"),
                'debit_normal' => $account->isDebitNormal(),
            ],
            'ledger' => $reports->accountLedger($account, $from, $to),
            'period' => $this->periodProps($from, $to, $preset),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = Account::create($this->validated($request));

        return back()->with('success', "Account “{$account->name}” added.");
    }

    public function update(Request $request, Account $account): RedirectResponse
    {
        $data = $this->validated($request, $account);
        // A system account keeps its type: automatic postings depend on it.
        if ($account->isSystem()) {
            $data = array_intersect_key($data, array_flip(['code', 'name', 'description']));
        }
        $account->update($data);

        return back()->with('success', "Account “{$account->name}” updated.");
    }

    public function destroy(Account $account): RedirectResponse
    {
        $blocker = match (true) {
            $account->isSystem() => 'it is used by automatic postings',
            $account->lines()->exists() => 'it has transactions. Mark it inactive instead',
            PaymentMode::where('account_id', $account->id)->exists() => 'a payment mode uses it',
            ExpenseCategory::where('account_id', $account->id)->exists() => 'an expense category uses it',
            default => null,
        };
        if ($blocker) {
            return back()->with('error', "“{$account->name}” cannot be deleted because {$blocker}.");
        }

        $account->delete();

        return back()->with('success', "Account “{$account->name}” deleted.");
    }

    private function validated(Request $request, ?Account $account = null): array
    {
        $companyId = $request->user()->current_company_id;
        $types = config('khataflow.account_types');

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-]+$/',
                Rule::unique('accounts')->where('company_id', $companyId)->ignore($account?->id)],
            'name' => ['required', 'string', 'max:100',
                Rule::unique('accounts')->where('company_id', $companyId)->ignore($account?->id)],
            'type' => ['required', Rule::in(array_keys($types))],
            'sub_type' => ['required', Rule::in(array_keys($types[$request->input('type')]['sub_types'] ?? []))],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ], [
            'code.regex' => 'Use letters, digits and hyphens only.',
            'sub_type.in' => 'Choose a section that belongs to the account type.',
        ]);

        return $data + ['is_active' => $request->boolean('is_active', true)];
    }
}
