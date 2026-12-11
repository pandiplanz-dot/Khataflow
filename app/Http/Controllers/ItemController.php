<?php

namespace App\Http\Controllers;

use App\Http\Requests\ItemRequest;
use App\Models\Item;
use App\Models\TaxRate;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Goods and services the company sells or buys. Items are company-scoped by the model.
 */
class ItemController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:items.view', only: ['index']),
            new Middleware('permission:items.create', only: ['create', 'store']),
            new Middleware('permission:items.edit', only: ['edit', 'update', 'updateStatus']),
            new Middleware('permission:items.delete', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), ['active', 'inactive', 'all'], true) ? $request->query('status') : 'active';
        $type = array_key_exists((string) $request->query('type'), config('khataflow.item_types')) ? $request->query('type') : 'all';

        $items = Item::with(['unit:id,name', 'taxRate:id,name,rate'])
            ->when($status !== 'all', fn ($q) => $q->where('is_active', $status === 'active'))
            ->when($type !== 'all', fn ($q) => $q->where('type', $type))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")
                ->orWhere('hsn_sac', 'like', "{$search}%")))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Item $i) => [
                'id' => $i->id,
                'type' => $i->type,
                'name' => $i->name,
                'sku' => $i->sku,
                'hsn_sac' => $i->hsn_sac,
                'unit' => $i->unit?->name,
                'tax_preference' => $i->tax_preference,
                'tax_rate' => $i->taxRate?->name,
                'selling_price' => $i->selling_price,
                'purchase_price' => $i->purchase_price,
                'is_active' => $i->is_active,
            ]);

        return Inertia::render('items/index', [
            'items' => $items,
            'filters' => ['search' => $search, 'status' => $status, 'type' => $type],
            'taxPreferences' => config('khataflow.tax_preferences'),
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(ItemRequest $request): RedirectResponse
    {
        $item = Item::create($request->itemData());

        return to_route('items.index')->with('success', "Item \"{$item->name}\" created.");
    }

    public function edit(Item $item): Response
    {
        return $this->form($item);
    }

    public function update(ItemRequest $request, Item $item): RedirectResponse
    {
        $item->update($request->itemData());

        return to_route('items.index')->with('success', "Item \"{$item->name}\" updated.");
    }

    public function updateStatus(Item $item): RedirectResponse
    {
        $item->update(['is_active' => ! $item->is_active]);

        return back()->with('success', "\"{$item->name}\" marked ".($item->is_active ? 'active' : 'inactive').'.');
    }

    public function destroy(Item $item): RedirectResponse
    {
        // Soft delete: invoices added in later modules keep their line items.
        $item->delete();

        return back()->with('success', "Item \"{$item->name}\" deleted.");
    }

    private function form(?Item $item): Response
    {
        return Inertia::render('items/form', [
            'item' => $item,
            'units' => Unit::orderBy('name')->get(['id', 'name', 'uqc']),
            'taxRates' => TaxRate::orderBy('rate')->get(['id', 'name', 'rate']),
            'defaultTaxRateId' => TaxRate::where('is_default', true)->value('id'),
            'taxPreferences' => config('khataflow.tax_preferences'),
            'itemTypes' => config('khataflow.item_types'),
        ]);
    }
}
