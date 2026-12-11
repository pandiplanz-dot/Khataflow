<?php

namespace App\Services;

use App\Models\Item;
use App\Models\TaxRate;

/**
 * Turns validated document lines into what the calculator and the line tables need:
 * the tax percentage comes from the company's own tax rate, the unit from the item.
 */
class DocumentLines
{
    public function prepare(array $lines): array
    {
        $rates = TaxRate::pluck('rate', 'id');
        $items = Item::withTrashed()->with('unit:id,name')
            ->whereIn('id', array_filter(array_column($lines, 'item_id')))
            ->get()->keyBy('id');

        return array_map(fn (array $line) => [
            'item_id' => $line['item_id'] ?? null,
            'name' => $line['name'],
            'description' => $line['description'] ?? null,
            'hsn_sac' => $line['hsn_sac'] ?? null,
            'unit' => isset($line['item_id']) ? $items->get($line['item_id'])?->unit?->name : null,
            'quantity' => $line['quantity'],
            'rate' => $line['rate'],
            'discount_percent' => $line['discount_percent'] ?? 0,
            'tax_preference' => $line['tax_preference'],
            'tax_rate' => $line['tax_preference'] === 'taxable' ? (float) $rates[$line['tax_rate_id']] : 0,
        ], $lines);
    }

    /** Header totals from a calculator result, ready to fill a document. */
    public static function totals(array $result): array
    {
        return array_intersect_key($result, array_flip(['subtotal', 'cgst_total', 'sgst_total', 'igst_total', 'round_off', 'total']));
    }
}
