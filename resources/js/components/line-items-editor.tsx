import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { type InvoiceTotals } from '@/lib/invoice-math';
import { cleanAmount, formatMoney, formatPercent } from '@/lib/money';
import { Plus, Trash2 } from 'lucide-react';

/**
 * The editable item table shared by invoices, estimates, credit notes and bills,
 * plus the helpers that turn rows into what the server expects.
 */

export interface CatalogItem {
    id: number;
    name: string;
    description: string | null;
    hsn_sac: string | null;
    unit: string | null;
    rate: string | null;
    tax_preference: string;
    tax_rate_id: number | null;
}

export interface SavedLine {
    item_id: number | null;
    name: string;
    description: string | null;
    hsn_sac: string | null;
    quantity: string;
    rate: string;
    discount_percent: string;
    tax_preference: string;
    tax_rate: string;
}

export interface TaxRateOption {
    id: number;
    name: string;
    rate: string;
}

/** One editable row. "tax" is "rate:<id>" for taxable lines, or the tax preference otherwise. */
export type EditorLine = {
    key: number;
    item_id: string;
    name: string;
    description: string;
    hsn_sac: string;
    quantity: string;
    rate: string;
    discount_percent: string;
    tax: string;
};

let nextKey = 1;
const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

export const isBlankLine = (l: EditorLine) => !l.name.trim() && !l.item_id;

export function newLine(defaultTaxRateId: number | null): EditorLine {
    return {
        key: nextKey++,
        item_id: '',
        name: '',
        description: '',
        hsn_sac: '',
        quantity: '1',
        rate: '',
        discount_percent: '',
        tax: defaultTaxRateId ? `rate:${defaultTaxRateId}` : 'exempt',
    };
}

/** A saved line stores the percentage, not the rate record: find the company rate with that percentage. */
export function lineFromSaved(l: SavedLine, taxRates: TaxRateOption[]): EditorLine {
    const match = taxRates.find((r) => Number(r.rate) === Number(l.tax_rate));
    return {
        key: nextKey++,
        item_id: str(l.item_id),
        name: l.name,
        description: str(l.description),
        hsn_sac: str(l.hsn_sac),
        quantity: String(Number(l.quantity)),
        rate: l.rate,
        discount_percent: Number(l.discount_percent) ? String(Number(l.discount_percent)) : '',
        tax: l.tax_preference !== 'taxable' ? l.tax_preference : match ? `rate:${match.id}` : '',
    };
}

export function taxPercentOf(tax: string, taxRates: TaxRateOption[]): number {
    if (!tax.startsWith('rate:')) return 0;
    return Number(taxRates.find((r) => `rate:${r.id}` === tax)?.rate ?? 0);
}

/** Rows ready for calculateInvoice(). */
export function linesForMath(lines: EditorLine[], taxRates: TaxRateOption[]) {
    return lines.map((l) => ({
        quantity: l.quantity,
        rate: l.rate,
        discount_percent: l.discount_percent,
        tax_percent: taxPercentOf(l.tax, taxRates),
    }));
}

/** Rows as the server validates them. Blank rows are dropped. */
export function linesForSubmit(lines: EditorLine[]) {
    return lines
        .filter((l) => !isBlankLine(l))
        .map((l) => ({
            item_id: l.item_id || null,
            name: l.name,
            description: l.description || null,
            hsn_sac: l.hsn_sac || null,
            quantity: l.quantity,
            rate: l.rate,
            discount_percent: l.discount_percent || 0,
            tax_preference: l.tax.startsWith('rate:') ? 'taxable' : l.tax || 'taxable',
            tax_rate_id: l.tax.startsWith('rate:') ? Number(l.tax.slice(5)) : null,
        }));
}

/**
 * Blank rows are not sent, so the server's "lines.3.rate" may be the 5th row on screen.
 * Call at submit; returns a lookup from screen row to the server's error message.
 */
export function lineErrorLookup(lines: EditorLine[]) {
    const sentIndex: (number | undefined)[] = [];
    let sent = 0;
    lines.forEach((l, i) => {
        sentIndex[i] = isBlankLine(l) ? undefined : sent++;
    });
    return (errors: Record<string, string>) => (i: number, field: string) => {
        const index = sentIndex[i];
        return index === undefined ? undefined : errors[`lines.${index}.${field}`];
    };
}

interface TableProps {
    lines: EditorLine[];
    setLines: (update: (prev: EditorLine[]) => EditorLine[]) => void;
    items: CatalogItem[];
    taxRates: TaxRateOption[];
    taxPreferences: Record<string, string>;
    defaultTaxRateId: number | null;
    chargesTax: boolean;
    interState: boolean;
    totals: InvoiceTotals;
    lineError: (i: number, field: string) => string | undefined;
    error?: string;
}

export function LineItemsTable({
    lines,
    setLines,
    items,
    taxRates,
    taxPreferences,
    defaultTaxRateId,
    chargesTax,
    interState,
    totals,
    lineError,
    error,
}: TableProps) {
    const updateLine = (key: number, changes: Partial<EditorLine>) => setLines((prev) => prev.map((l) => (l.key === key ? { ...l, ...changes } : l)));

    const pickItem = (key: number, itemId: string) => {
        const item = items.find((i) => String(i.id) === itemId);
        if (!item) return updateLine(key, { item_id: '' });
        updateLine(key, {
            item_id: itemId,
            name: item.name,
            description: str(item.description),
            hsn_sac: str(item.hsn_sac),
            rate: item.rate ? String(Number(item.rate)) : '',
            tax: item.tax_preference === 'taxable' ? (item.tax_rate_id ? `rate:${item.tax_rate_id}` : '') : item.tax_preference,
        });
    };

    const removeLine = (key: number) =>
        setLines((prev) => {
            const rest = prev.filter((l) => l.key !== key);
            return rest.length ? rest : [newLine(defaultTaxRateId)];
        });

    return (
        <>
            <div className="overflow-x-auto rounded-lg border">
                <table className="w-full min-w-[900px] text-sm">
                    <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                        <tr>
                            <th className="px-3 py-2 font-medium">Item</th>
                            <th className="w-28 px-3 py-2 font-medium">HSN/SAC</th>
                            <th className="w-24 px-3 py-2 text-right font-medium">Qty</th>
                            <th className="w-32 px-3 py-2 text-right font-medium">Rate (₹)</th>
                            <th className="w-20 px-3 py-2 text-right font-medium">Disc %</th>
                            <th className="w-40 px-3 py-2 font-medium">Tax</th>
                            <th className="w-32 px-3 py-2 text-right font-medium">Amount</th>
                            <th className="w-10" />
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {lines.map((line, i) => (
                            <tr key={line.key} className="align-top">
                                <td className="space-y-2 px-3 py-2">
                                    <NativeSelect
                                        aria-label={`Item for row ${i + 1}`}
                                        value={line.item_id}
                                        onChange={(e) => pickItem(line.key, e.target.value)}
                                        className="h-9"
                                    >
                                        <option value="">{items.length ? 'Pick an item, or type below' : 'Type the item below'}</option>
                                        {items.map((it) => (
                                            <option key={it.id} value={it.id}>
                                                {it.name}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                    <Input
                                        aria-label={`Name for row ${i + 1}`}
                                        placeholder="Item name"
                                        value={line.name}
                                        onChange={(e) => updateLine(line.key, { name: e.target.value })}
                                        className="h-9"
                                        maxLength={150}
                                    />
                                    <InputError message={lineError(i, 'name')} />
                                    <Textarea
                                        aria-label={`Description for row ${i + 1}`}
                                        placeholder="Description (optional)"
                                        value={line.description}
                                        onChange={(e) => updateLine(line.key, { description: e.target.value })}
                                        rows={1}
                                        className="min-h-9 text-xs"
                                    />
                                </td>
                                <td className="px-3 py-2">
                                    <Input
                                        aria-label={`HSN/SAC for row ${i + 1}`}
                                        inputMode="numeric"
                                        value={line.hsn_sac}
                                        onChange={(e) => updateLine(line.key, { hsn_sac: e.target.value.replace(/\D/g, '').slice(0, 8) })}
                                        className="h-9 font-mono"
                                    />
                                    <InputError message={lineError(i, 'hsn_sac')} />
                                </td>
                                <td className="px-3 py-2">
                                    <Input
                                        aria-label={`Quantity for row ${i + 1}`}
                                        inputMode="decimal"
                                        value={line.quantity}
                                        onChange={(e) => updateLine(line.key, { quantity: e.target.value.replace(/[^\d.]/g, '') })}
                                        className="h-9 text-right tabular-nums"
                                    />
                                    <InputError message={lineError(i, 'quantity')} />
                                </td>
                                <td className="px-3 py-2">
                                    <Input
                                        aria-label={`Rate for row ${i + 1}`}
                                        inputMode="decimal"
                                        value={line.rate}
                                        onChange={(e) => updateLine(line.key, { rate: cleanAmount(e.target.value) })}
                                        placeholder="0.00"
                                        className="h-9 text-right tabular-nums"
                                    />
                                    <InputError message={lineError(i, 'rate')} />
                                </td>
                                <td className="px-3 py-2">
                                    <Input
                                        aria-label={`Discount for row ${i + 1}`}
                                        inputMode="decimal"
                                        value={line.discount_percent}
                                        onChange={(e) => updateLine(line.key, { discount_percent: cleanAmount(e.target.value) })}
                                        placeholder="0"
                                        className="h-9 text-right tabular-nums"
                                    />
                                    <InputError message={lineError(i, 'discount_percent')} />
                                </td>
                                <td className="px-3 py-2">
                                    <NativeSelect
                                        aria-label={`Tax for row ${i + 1}`}
                                        value={line.tax}
                                        onChange={(e) => updateLine(line.key, { tax: e.target.value })}
                                        className="h-9"
                                        disabled={!chargesTax}
                                    >
                                        <option value="">Choose</option>
                                        {taxRates.map((r) => (
                                            <option key={r.id} value={`rate:${r.id}`}>
                                                {interState ? 'IGST' : 'GST'} {formatPercent(r.rate)}
                                            </option>
                                        ))}
                                        {Object.entries(taxPreferences)
                                            .filter(([v]) => v !== 'taxable')
                                            .map(([v, label]) => (
                                                <option key={v} value={v}>
                                                    {label}
                                                </option>
                                            ))}
                                    </NativeSelect>
                                    <InputError message={lineError(i, 'tax_rate_id')} />
                                </td>
                                <td className="px-3 py-2 pt-4 text-right font-medium tabular-nums">{formatMoney(totals.lines[i]?.taxable ?? 0)}</td>
                                <td className="px-1 py-2">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Remove row ${i + 1}`}
                                        onClick={() => removeLine(line.key)}
                                    >
                                        <Trash2 className="text-muted-foreground size-4" />
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <InputError message={error} />
            <Button type="button" variant="outline" size="sm" onClick={() => setLines((prev) => [...prev, newLine(defaultTaxRateId)])}>
                <Plus className="size-4" /> Add row
            </Button>
        </>
    );
}

export function TotalsBox({
    totals,
    chargesTax,
    interState,
    roundOff,
    children,
}: {
    totals: InvoiceTotals;
    chargesTax: boolean;
    interState: boolean;
    roundOff: boolean;
    children?: React.ReactNode;
}) {
    return (
        <div className="bg-muted/30 h-fit rounded-lg border p-4 text-sm">
            <TotalRow label="Sub total" value={totals.subtotal} />
            {chargesTax &&
                (interState ? (
                    <TotalRow label="IGST" value={totals.igst} />
                ) : (
                    <>
                        <TotalRow label="CGST" value={totals.cgst} />
                        <TotalRow label="SGST" value={totals.sgst} />
                    </>
                ))}
            {roundOff && <TotalRow label="Round off" value={totals.roundOff} />}
            <div className="mt-2 flex justify-between border-t pt-3 text-base font-semibold">
                <span>Total</span>
                <span className="tabular-nums">{formatMoney(totals.total)}</span>
            </div>
            {children}
        </div>
    );
}

export function TotalRow({ label, value }: { label: string; value: number }) {
    return (
        <div className="flex justify-between py-1">
            <span className="text-muted-foreground">{label}</span>
            <span className="tabular-nums">{formatMoney(value)}</span>
        </div>
    );
}
