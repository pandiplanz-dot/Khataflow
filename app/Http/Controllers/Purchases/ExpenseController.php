<?php

namespace App\Http\Controllers\Purchases;

use App\Http\Controllers\Controller;
use App\Http\Requests\ExpenseRequest;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMode;
use App\Models\TaxRate;
use App\Services\Attachments;
use App\Services\BillService;
use App\Services\InvoiceCalculator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Expenses paid directly, with the GST inside them worked out for input-tax reporting.
 */
class ExpenseController extends Controller implements HasMiddleware
{
    public function __construct(private Attachments $attachments, private InvoiceCalculator $calculator) {}

    public static function middleware(): array
    {
        return [
            new Middleware('permission:expenses.view', only: ['index', 'receipt']),
            new Middleware('permission:expenses.create', only: ['create', 'store']),
            new Middleware('permission:expenses.edit', only: ['edit', 'update']),
            new Middleware('permission:expenses.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $categoryId = $request->integer('category') ?: null;

        $query = Expense::query()
            ->when($categoryId, fn ($q) => $q->where('expense_category_id', $categoryId))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('reference', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%")
                ->orWhereHas('contact', fn ($q) => $q->where('display_name', 'like', "%{$search}%"))));

        $expenses = (clone $query)->with(['category:id,name', 'contact:id,display_name', 'mode:id,name'])
            ->orderByDesc('expense_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Expense $e) => [
                'id' => $e->id,
                'expense_date' => $e->expense_date->format('Y-m-d'),
                'category' => $e->category?->name,
                'vendor' => $e->contact?->display_name,
                'mode' => $e->mode?->name,
                'reference' => $e->reference,
                'tax' => number_format((float) $e->cgst_amount + (float) $e->sgst_amount + (float) $e->igst_amount, 2, '.', ''),
                'total' => $e->total,
                'has_receipt' => (bool) $e->receipt_path,
            ]);

        return Inertia::render('expenses/index', [
            'expenses' => $expenses,
            'categories' => ExpenseCategory::orderBy('name')->get(['id', 'name']),
            'filters' => ['search' => $search, 'category' => $categoryId],
            'summary' => [
                'thisMonth' => Expense::whereBetween('expense_date', [today()->startOfMonth(), today()->endOfMonth()])->sum('total'),
                'gstThisMonth' => Expense::whereBetween('expense_date', [today()->startOfMonth(), today()->endOfMonth()])
                    ->selectRaw('COALESCE(SUM(cgst_amount + sgst_amount + igst_amount), 0) as gst')->value('gst'),
                'filteredTotal' => $query->sum('total'),
            ],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        $data = $this->expenseData($request);
        if ($request->hasFile('receipt')) {
            $file = $this->attachments->store($request->file('receipt'), $request->user()->current_company_id, 'receipts');
            $data += ['receipt_path' => $file['path'], 'receipt_name' => $file['name']];
        }

        Expense::create($data + ['created_by' => $request->user()->id]);

        return to_route('expenses.index')->with('success', 'Expense recorded.');
    }

    public function edit(Expense $expense): Response
    {
        return $this->form($expense);
    }

    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $data = $this->expenseData($request);
        if ($request->hasFile('receipt') || $request->boolean('remove_receipt')) {
            $this->attachments->delete($expense->receipt_path);
            $data += ['receipt_path' => null, 'receipt_name' => null];
        }
        if ($request->hasFile('receipt')) {
            $file = $this->attachments->store($request->file('receipt'), $request->user()->current_company_id, 'receipts');
            $data = array_merge($data, ['receipt_path' => $file['path'], 'receipt_name' => $file['name']]);
        }

        $expense->update($data);

        return to_route('expenses.index')->with('success', 'Expense updated.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->attachments->delete($expense->receipt_path);
        $expense->delete();

        return back()->with('success', 'Expense deleted.');
    }

    public function receipt(Expense $expense): StreamedResponse
    {
        abort_unless($expense->receipt_path, 404);

        return $this->attachments->response($expense->receipt_path, $expense->receipt_name ?? 'receipt');
    }

    /** The validated fields plus the GST split, worked out on the server from the rate's percentage. */
    private function expenseData(ExpenseRequest $request): array
    {
        $data = $request->safe()->except(['amount', 'tax_rate_id', 'receipt', 'remove_receipt']);
        $company = $request->user()->currentCompany;
        $percent = $request->validated('tax_rate_id') ? (float) TaxRate::findOrFail($request->validated('tax_rate_id'))->rate : 0.0;

        // A vendor in another state (or abroad) charges IGST; otherwise CGST + SGST.
        $vendor = $request->validated('contact_id') ? Contact::find($request->validated('contact_id')) : null;
        $interState = $vendor ? BillService::isInterState($vendor, $company, $vendor->place_of_supply_id) : false;

        return $data + ['tax_rate' => $percent, 'is_inter_state' => $interState]
            + $this->calculator->expense($request->validated('amount'), $percent, (bool) $data['amount_includes_tax'], $interState);
    }

    private function form(?Expense $expense): Response
    {
        $company = auth()->user()->currentCompany;

        return Inertia::render('expenses/form', [
            'expense' => $expense ? $expense->toArray() + [
                'has_receipt' => (bool) $expense->receipt_path,
                'tax_rate_id' => (float) $expense->tax_rate > 0
                    ? TaxRate::where('rate', $expense->tax_rate)->value('id')
                    : null,
                // Show what was typed: the total if tax was included, else the amount before tax.
                'amount' => $expense->amount_includes_tax ? $expense->total : $expense->taxable_amount,
            ] : null,
            'categories' => ExpenseCategory::orderBy('name')->get(['id', 'name']),
            'vendors' => Contact::ofType(Contact::VENDOR)
                ->where(fn ($q) => $q->where('is_active', true)->when($expense?->contact_id, fn ($q) => $q->orWhere('id', $expense->contact_id)))
                ->orderBy('display_name')
                ->get(['id', 'display_name', 'gst_treatment', 'place_of_supply_id']),
            'modes' => PaymentMode::orderBy('id')->get(['id', 'name']),
            'taxRates' => TaxRate::orderBy('rate')->get(['id', 'name', 'rate']),
            'settings' => ['state_id' => $company->state_id],
        ]);
    }
}
