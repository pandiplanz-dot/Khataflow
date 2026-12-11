<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\BankStatementLine;
use App\Services\Ledger;
use App\Services\NumberSeries;
use App\Services\Reconciler;
use App\Services\Reports;
use App\Services\StatementImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bank accounts, statement imports and reconciliation.
 */
class BankingController extends Controller implements HasMiddleware
{
    public function __construct(private Reconciler $reconciler) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:banking.view', only: ['index', 'show', 'sample']),
            new Middleware('permission:banking.reconcile', except: ['index', 'show', 'sample']),
        ];
    }

    public function index(): Response
    {
        $accounts = Account::where('sub_type', 'bank')->orderBy('code')->orderBy('name')->get();
        $book = DB::table('journal_lines')->whereIn('account_id', $accounts->pluck('id'))
            ->groupBy('account_id')->selectRaw('account_id, SUM(debit) - SUM(credit) as balance')->pluck('balance', 'account_id');
        $open = BankStatementLine::whereIn('account_id', $accounts->pluck('id'))->whereNull('journal_line_id')->whereNull('ignored_at')
            ->groupBy('account_id')->selectRaw('account_id, COUNT(*) as n')->pluck('n', 'account_id');

        return Inertia::render('banking/index', [
            'accounts' => $accounts->map(fn (Account $a) => $a->only(['id', 'code', 'name', 'bank_name', 'bank_account_number', 'bank_ifsc', 'is_active']) + [
                'book_balance' => Ledger::rupees(Ledger::paise($book[$a->id] ?? 0)),
                'statement_balance' => $this->statementBalance($a),
                'to_reconcile' => (int) ($open[$a->id] ?? 0),
            ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = Account::create($this->validated($request) + ['type' => 'asset', 'sub_type' => 'bank']);

        return to_route('banking.show', $account)->with('success', "Bank account “{$account->name}” added. Import a statement to start reconciling.");
    }

    public function update(Request $request, Account $account): RedirectResponse
    {
        $this->ensureBank($account);
        $account->update($this->validated($request, $account));

        return back()->with('success', "Bank account “{$account->name}” updated.");
    }

    public function show(Request $request, Account $account): Response
    {
        $this->ensureBank($account);
        $showMatched = $request->boolean('matched');

        $statement = BankStatementLine::where('account_id', $account->id)->orderBy('txn_date')->orderBy('id')->get();
        $open = $statement->filter->isOpen()->values();
        $bookLines = $this->reconciler->openBookLines($account);
        $suggestions = $this->reconciler->suggestions($open, $bookLines);

        $matchedLines = $statement->whereNotNull('journal_line_id');
        $matchedBook = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->whereIn('l.id', $matchedLines->pluck('journal_line_id'))
            ->get(['l.id', 'e.id as entry_id', 'e.entry_date', 'e.narration', 'e.source_type', 'e.source_id', 'e.journal_number'])
            ->keyBy('id');

        $book = DB::table('journal_lines')->where('account_id', $account->id)->selectRaw('COALESCE(SUM(debit),0) - COALESCE(SUM(credit),0) as b')->value('b');

        return Inertia::render('banking/show', [
            'account' => $account->only(['id', 'code', 'name', 'bank_name', 'bank_account_number', 'bank_ifsc']),
            'summary' => [
                'book_balance' => Ledger::rupees(Ledger::paise($book)),
                'statement_balance' => $this->statementBalance($account),
                'open_statement' => $open->count(),
                'open_book' => $bookLines->count(),
                'matched' => $matchedLines->count(),
                'ignored' => $statement->whereNotNull('ignored_at')->count(),
            ],
            'open' => $open->map(fn (BankStatementLine $l) => $this->lineData($l) + ['suggestions' => $suggestions[$l->id] ?? []]),
            'bookLines' => $bookLines,
            'done' => $showMatched
                ? $statement->reject->isOpen()->sortByDesc('txn_date')->values()->map(fn (BankStatementLine $l) => $this->lineData($l) + [
                    'ignored' => $l->ignored_at !== null,
                    'book' => ($b = $matchedBook[$l->journal_line_id] ?? null) ? [
                        'date' => $b->entry_date,
                        'narration' => $b->narration,
                        'source' => Reports::sourceLink($b->source_type, $b->source_id, $b->entry_id, $b->journal_number),
                    ] : null,
                ])
                : null,
            'showMatched' => $showMatched,
            'recordAccounts' => Account::where('is_active', true)->where('id', '!=', $account->id)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', config('khataflow.journal_locked_accounts')))
                ->orderBy('code')->get(['id', 'code', 'name', 'type']),
            'types' => collect(config('khataflow.account_types'))->map(fn ($t) => $t['label']),
            'window' => Reconciler::DAYS_WINDOW,
        ]);
    }

    public function import(Request $request, Account $account, StatementImporter $importer): RedirectResponse
    {
        $this->ensureBank($account);
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']], ['file.mimes' => 'Upload the statement as a CSV file.']);

        $result = $importer->import($account, $request->file('file'));
        $matched = $this->reconciler->autoMatch($account);

        $message = "{$result['imported']} transactions imported";
        $message .= $result['skipped'] ? ", {$result['skipped']} already there" : '';
        $message .= $matched ? ", {$matched} matched automatically." : '.';

        return back()->with('success', $message);
    }

    public function autoMatch(Account $account): RedirectResponse
    {
        $this->ensureBank($account);
        $matched = $this->reconciler->autoMatch($account);

        return back()->with($matched ? 'success' : 'error', $matched ? "{$matched} transactions matched." : 'No transaction has a single clear match.');
    }

    public function match(Request $request, BankStatementLine $line): RedirectResponse
    {
        $data = $request->validate(['journal_line_id' => ['required', 'integer']]);
        $this->reconciler->match($line, (int) $data['journal_line_id']);

        return back()->with('success', 'Matched.');
    }

    public function unmatch(BankStatementLine $line): RedirectResponse
    {
        $line->update(['journal_line_id' => null, 'ignored_at' => null]);

        return back()->with('success', 'Moved back to the lines to reconcile.');
    }

    public function ignore(BankStatementLine $line): RedirectResponse
    {
        if (! $line->isOpen()) {
            return back()->with('error', 'Only unmatched lines can be ignored.');
        }
        $line->update(['ignored_at' => now()]);

        return back()->with('success', 'Line ignored. It no longer needs a match.');
    }

    public function record(Request $request, BankStatementLine $line, NumberSeries $numbers): RedirectResponse
    {
        $locked = config('khataflow.journal_locked_accounts');
        $data = $request->validate([
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')
                ->where('company_id', $request->user()->current_company_id)->where('is_active', true)
                ->whereNot('id', $line->account_id)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', $locked))],
        ], ['account_id.exists' => 'Choose another active account (not receivable or payable).']);

        $journal = $this->reconciler->recordAndMatch($line, Account::findOrFail($data['account_id']), $request->user(), $numbers);

        return back()->with('success', "Recorded as journal {$journal->journal_number} and matched.");
    }

    /** Undo an import: removes its lines that are not matched yet. */
    public function destroyBatch(Account $account, string $batch): RedirectResponse
    {
        $this->ensureBank($account);
        $removed = BankStatementLine::where('account_id', $account->id)->where('import_batch', $batch)->whereNull('journal_line_id')->delete();

        return back()->with('success', "{$removed} imported lines removed.");
    }

    public function sample(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo "Date,Narration,Chq./Ref.No.,Withdrawal Amt.,Deposit Amt.,Closing Balance\n";
            echo '01/'.now()->format('m/Y').",UPI-RECEIVED FROM CUSTOMER,UTR1234,,5000.00,5000.00\n";
            echo '02/'.now()->format('m/Y').",BANK CHARGES,,118.00,,4882.00\n";
        }, 'khataflow-statement-sample.csv', ['Content-Type' => 'text/csv']);
    }

    /** The bank's balance after the last imported line that carries one; otherwise the sum of lines. */
    private function statementBalance(Account $account): ?string
    {
        $last = BankStatementLine::where('account_id', $account->id)->whereNotNull('balance')
            ->orderByDesc('txn_date')->orderByDesc('id')->value('balance');
        if ($last !== null) {
            return Ledger::rupees(Ledger::paise($last));
        }
        $sum = BankStatementLine::where('account_id', $account->id)->sum('amount');

        return BankStatementLine::where('account_id', $account->id)->exists() ? Ledger::rupees(Ledger::paise($sum)) : null;
    }

    private function lineData(BankStatementLine $l): array
    {
        return $l->only(['id', 'txn_date', 'description', 'reference', 'amount', 'balance', 'import_batch']);
    }

    private function ensureBank(Account $account): void
    {
        abort_unless($account->sub_type === 'bank', 404);
    }

    private function validated(Request $request, ?Account $account = null): array
    {
        $companyId = $request->user()->current_company_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('accounts')->where('company_id', $companyId)->ignore($account?->id)],
            'code' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('accounts')->where('company_id', $companyId)->ignore($account?->id)],
            'bank_name' => ['nullable', 'string', 'max:100'],
            'bank_account_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9A-Za-z]+$/'],
            'bank_ifsc' => ['nullable', 'string', 'regex:/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/'],
        ], [
            'bank_ifsc.regex' => 'Enter an 11-character IFSC, such as HDFC0001234.',
            'bank_account_number.regex' => 'Use digits and letters only.',
        ]);
        $data['bank_ifsc'] = isset($data['bank_ifsc']) ? strtoupper($data['bank_ifsc']) : null;

        return $data;
    }
}
