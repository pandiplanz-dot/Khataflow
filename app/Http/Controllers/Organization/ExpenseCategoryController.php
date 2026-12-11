<?php

namespace App\Http\Controllers\Organization;

use App\Http\Controllers\Controller;
use App\Models\ExpenseCategory;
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
            'categories' => ExpenseCategory::withCount('expenses')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $category = ExpenseCategory::create($this->validated($request));

        return back()->with('success', "Category \"{$category->name}\" added.");
    }

    public function update(Request $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        $expenseCategory->update($this->validated($request, $expenseCategory));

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
        return $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('expense_categories')->where('company_id', $request->user()->current_company_id)->ignore($category?->id)],
        ], ['name.unique' => 'A category with this name already exists.']);
    }
}
