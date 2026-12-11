<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Services\Ledger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseCategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('organization/expense-categories', [
            'categories' => ExpenseCategory::with('account:id,code,name')->withCount('expenses')->orderBy('name')->get(['id', 'name', 'account_id']),
            'accounts' => Account::where('type', 'expense')->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $category = ExpenseCategory::create($this->validated($request));

        return back()->with('success', "Category \"{$category->name}\" added.");
    }

    public function update(Request $request, ExpenseCategory $expenseCategory, Ledger $ledger): RedirectResponse
    {
        $expenseCategory->update($this->validated($request, $expenseCategory));

        // Re-post past expenses so they move to the newly chosen account.
        if ($expenseCategory->wasChanged('account_id')) {
            $expenseCategory->expenses->each(fn ($expense) => $ledger->sync($expense));
        }

        return back()->with('success', "Category \"{$expenseCategory->name}\" updated.");
    }

    public function destroy(ExpenseCategory $expenseCategory): RedirectResponse
    {
        if ($expenseCategory->expenses()->exists()) {
            return back()->with('error', "\"{$expenseCategory->name}\" is used by expenses and cannot be deleted. Rename it instead.");
        }

        $expenseCategory->delete();

        return back()->with('success', "Category \"{$expenseCategory->name}\" deleted.");
    }

    private function validated(Request $request, ?ExpenseCategory $category = null): array
    {
        $companyId = $request->user()->current_company_id;

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('expense_categories')->where('company_id', $companyId)->ignore($category?->id)],
            // Left empty on a new category: an expense account of the same name is created.
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')->where('company_id', $companyId)->where('type', 'expense')],
        ], [
            'name.unique' => 'A category with this name already exists.',
            'account_id.exists' => 'Choose an expense account.',
        ]);

        return array_filter($data, fn ($v) => $v !== null);
    }
}
