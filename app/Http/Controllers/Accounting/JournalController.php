<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\JournalRequest;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\NumberSeries;
use App\Services\Reports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manual journals: adjustments that no document covers, such as capital introduced,
 * depreciation or a loan taken.
 */
class JournalController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:journals.view', only: ['index', 'show']),
            new Middleware('permission:journals.create', only: ['create', 'store']),
            new Middleware('permission:journals.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $journals = JournalEntry::whereNull('source_type')
            ->withSum('lines', 'debit')
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('journal_number', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhere('narration', 'like', "%{$search}%")))
            ->orderByDesc('entry_date')->orderByDesc('id')
            ->paginate(15)->withQueryString()
            ->through(fn (JournalEntry $j) => $j->only(['id', 'journal_number', 'entry_date', 'reference', 'narration']) + [
                'amount' => number_format((float) $j->lines_sum_debit, 2, '.', ''),
            ]);

        return Inertia::render('accounting/journals/index', ['journals' => $journals, 'filters' => ['search' => $search]]);
    }

    public function create(Request $request, NumberSeries $numbers): Response
    {
        $locked = config('khataflow.journal_locked_accounts');

        return Inertia::render('accounting/journals/form', [
            'accounts' => Account::where('is_active', true)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', $locked))
                ->orderBy('code')->orderBy('name')
                ->get(['id', 'code', 'name', 'type']),
            'types' => collect(config('khataflow.account_types'))->map(fn ($t) => $t['label']),
            'nextNumber' => $numbers->preview($request->user()->currentCompany, 'journal', today()),
        ]);
    }

    public function store(JournalRequest $request, NumberSeries $numbers): RedirectResponse
    {
        $company = $request->user()->currentCompany;
        $data = $request->validated();

        $journal = DB::transaction(function () use ($company, $request, $data, $numbers) {
            $journal = JournalEntry::create([
                'entry_date' => $data['entry_date'],
                'journal_number' => $numbers->next($company, 'journal', Carbon::parse($data['entry_date']),
                    fn (string $n) => JournalEntry::where('journal_number', $n)->exists()),
                'reference' => $data['reference'] ?? null,
                'narration' => $data['narration'],
                'created_by' => $request->user()->id,
            ]);
            foreach ($data['lines'] as $line) {
                $journal->lines()->create(['company_id' => $company->id] + $line);
            }

            return $journal;
        });

        return to_route('journals.show', $journal)->with('success', "Journal {$journal->journal_number} recorded.");
    }

    public function show(JournalEntry $journal): Response
    {
        $journal->load(['lines.account:id,code,name', 'lines.contact:id,display_name', 'creator:id,name']);

        return Inertia::render('accounting/journals/show', [
            'journal' => $journal->only(['id', 'journal_number', 'entry_date', 'reference', 'narration', 'created_at']) + [
                'is_manual' => $journal->isManual(),
                'source' => Reports::sourceLink($journal->source_type, $journal->source_id, $journal->id, $journal->journal_number),
                'created_by' => $journal->creator?->name,
                'lines' => $journal->lines->map(fn ($l) => [
                    'id' => $l->id,
                    'account' => $l->account->only(['id', 'code', 'name']),
                    'contact' => $l->contact?->display_name,
                    'description' => $l->description,
                    'debit' => (float) $l->debit ? $l->debit : null,
                    'credit' => (float) $l->credit ? $l->credit : null,
                ]),
                'total' => number_format((float) $journal->lines->sum('debit'), 2, '.', ''),
            ],
        ]);
    }

    public function destroy(JournalEntry $journal): RedirectResponse
    {
        if (! $journal->isManual()) {
            return back()->with('error', 'This entry was made by a document. Change or delete the document instead.');
        }

        $journal->delete();

        return to_route('journals.index')->with('success', "Journal {$journal->journal_number} deleted.");
    }
}
