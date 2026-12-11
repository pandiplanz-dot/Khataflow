import { FormField, FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { addDays, calculateInvoice, today } from '@/lib/invoice-math';
import { cleanAmount, formatMoney, formatPercent } from '@/lib/money';
import { type PaymentTerm, type State } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Info, LoaderCircle, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useMemo, useRef } from 'react';

interface Customer {
    id: number;
    display_name: string;
    company_name: string | null;
    gstin: string | null;
    gst_treatment: string;
    place_of_supply_id: number | null;
    payment_term_id: number | null;
}

interface CatalogItem {
    id: number;
    name: string;
    description: string | null;
    hsn_sac: string | null;
    unit: string | null;
    rate: string | null;
    tax_preference: string;
    tax_rate_id: number | null;
}

interface SavedLine {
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

interface SavedInvoice {
    id: number;
    contact_id: number;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    payment_term_id: number | null;
    place_of_supply_id: number | null;
    customer_notes: string | null;
    terms: string | null;
    status: string;
    items: SavedLine[];
}

interface Props {
    invoice: SavedInvoice | null;
    customers: Customer[];
    items: CatalogItem[];
    taxRates: { id: number; name: string; rate: string }[];
    defaultTaxRateId: number | null;
    paymentTerms: PaymentTerm[];
    states: State[];
    taxPreferences: Record<string, string>;
    settings: { state_id: number; charges_tax: boolean; round_off: boolean; terms: string | null; notes: string | null };
    nextNumber?: string;
    preselectedCustomerId?: number | null;
}

/** One editable row. "tax" is "rate:<id>" for taxable lines, or the tax preference otherwise. */
type Line = {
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

type FormData = {
    contact_id: string;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    payment_term_id: string;
    place_of_supply_id: string;
    customer_notes: string;
    terms: string;
    lines: Line[];
};

let nextKey = 1;
const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));
const isBlank = (l: Line) => !l.name.trim() && !l.item_id;

export default function InvoiceForm(props: Props) {
    const { invoice, customers, items, taxRates, defaultTaxRateId, paymentTerms, states, taxPreferences, settings, nextNumber } = props;
    const can = useCan();
    const isEdit = invoice !== null;
    const pageTitle = isEdit ? `Edit ${invoice.invoice_number}` : 'New invoice';

    const emptyLine = (): Line => ({
        key: nextKey++,
        item_id: '',
        name: '',
        description: '',
        hsn_sac: '',
        quantity: '1',
        rate: '',
        discount_percent: '',
        tax: defaultTaxRateId ? `rate:${defaultTaxRateId}` : 'exempt',
    });

    // A saved line stores the percentage, not the rate record: find the company rate with that percentage.
    const savedTax = (l: SavedLine) => {
        if (l.tax_preference !== 'taxable') return l.tax_preference;
        const match = taxRates.find((r) => Number(r.rate) === Number(l.tax_rate));
        return match ? `rate:${match.id}` : '';
    };

    const initial = (): FormData => {
        if (invoice) {
            return {
                contact_id: String(invoice.contact_id),
                invoice_number: invoice.invoice_number,
                invoice_date: invoice.invoice_date,
                due_date: invoice.due_date,
                payment_term_id: str(invoice.payment_term_id),
                place_of_supply_id: str(invoice.place_of_supply_id),
                customer_notes: str(invoice.customer_notes),
                terms: str(invoice.terms),
                lines: invoice.items.map((l) => ({
                    key: nextKey++,
                    item_id: str(l.item_id),
                    name: l.name,
                    description: str(l.description),
                    hsn_sac: str(l.hsn_sac),
                    quantity: String(Number(l.quantity)),
                    rate: l.rate,
                    discount_percent: Number(l.discount_percent) ? String(Number(l.discount_percent)) : '',
                    tax: savedTax(l),
                })),
            };
        }
        const date = today();
        const base: FormData = {
            contact_id: '',
            invoice_number: nextNumber ?? '',
            invoice_date: date,
            due_date: date,
            payment_term_id: '',
            place_of_supply_id: '',
            customer_notes: str(settings.notes),
            terms: str(settings.terms),
            lines: [emptyLine()],
        };
        const pre = customers.find((c) => c.id === props.preselectedCustomerId);
        return pre ? { ...base, ...customerDefaults(pre, base.invoice_date) } : base;
    };

    function customerDefaults(c: Customer, invoiceDate: string) {
        const term = paymentTerms.find((t) => t.id === c.payment_term_id);
        return {
            contact_id: String(c.id),
            place_of_supply_id: c.gst_treatment === 'overseas' ? '' : str(c.place_of_supply_id),
            payment_term_id: str(c.payment_term_id),
            due_date: term ? addDays(invoiceDate, term.days) : invoiceDate,
        };
    }

    const { data, setData, transform, post, put, errors, processing } = useForm<FormData>(initial());
    const errorIndex = useRef<number[]>([]);

    const customer = customers.find((c) => String(c.id) === data.contact_id);
    const overseas = customer?.gst_treatment === 'overseas';
    const interState =
        overseas || customer?.gst_treatment === 'sez' || (data.place_of_supply_id !== '' && Number(data.place_of_supply_id) !== settings.state_id);
    const companyState = states.find((s) => s.id === settings.state_id);

    const taxPercent = (tax: string) => {
        if (!tax.startsWith('rate:')) return 0;
        return Number(taxRates.find((r) => `rate:${r.id}` === tax)?.rate ?? 0);
    };

    const totals = useMemo(
        () =>
            calculateInvoice(
                data.lines.map((l) => ({ quantity: l.quantity, rate: l.rate, discount_percent: l.discount_percent, tax_percent: taxPercent(l.tax) })),
                interState,
                settings.charges_tax,
                settings.round_off,
            ),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [data.lines, interState],
    );

    const onCustomerChange = (id: string) => {
        const c = customers.find((x) => String(x.id) === id);
        setData((prev) => ({ ...prev, contact_id: id, ...(c ? customerDefaults(c, prev.invoice_date) : {}) }));
    };

    const onTermChange = (id: string) => {
        const term = paymentTerms.find((t) => String(t.id) === id);
        setData((prev) => ({ ...prev, payment_term_id: id, due_date: term ? addDays(prev.invoice_date, term.days) : prev.due_date }));
    };

    const onDateChange = (date: string) => {
        const term = paymentTerms.find((t) => String(t.id) === data.payment_term_id);
        setData((prev) => ({ ...prev, invoice_date: date, due_date: term && date ? addDays(date, term.days) : prev.due_date }));
    };

    const updateLine = (key: number, changes: Partial<Line>) =>
        setData((prev) => ({ ...prev, lines: prev.lines.map((l) => (l.key === key ? { ...l, ...changes } : l)) }));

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
        setData((prev) => {
            const lines = prev.lines.filter((l) => l.key !== key);
            return { ...prev, lines: lines.length ? lines : [emptyLine()] };
        });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        // Blank rows are dropped before sending; remember where each sent row sits so errors land on the right row.
        errorIndex.current = [];
        data.lines.forEach((l, i) => {
            if (!isBlank(l)) errorIndex.current[i] = errorIndex.current.filter((x) => x !== undefined).length;
        });

        transform((d) => ({
            ...d,
            auto_number: !isEdit && d.invoice_number === nextNumber,
            lines: d.lines
                .filter((l) => !isBlank(l))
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
                })),
        }));

        if (isEdit) put(route('invoices.update', invoice.id), { preserveScroll: true });
        else post(route('invoices.store'), { preserveScroll: true });
    };

    const lineError = (i: number, field: string) => {
        const sent = errorIndex.current[i];
        return sent === undefined ? undefined : (errors as Record<string, string>)[`lines.${sent}.${field}`];
    };

    const taxHint = !customer
        ? null
        : !settings.charges_tax
          ? 'Your company has no GSTIN, so this is a bill of supply and no GST is charged.'
          : overseas
            ? 'Export: IGST applies (or zero-rated if you export under LUT).'
            : customer.gst_treatment === 'sez'
              ? 'SEZ supply: always charged as IGST.'
              : data.place_of_supply_id
                ? interState
                    ? `Supply outside ${companyState?.name ?? 'your state'}: IGST applies.`
                    : `Supply within ${companyState?.name ?? 'your state'}: CGST + SGST apply.`
                : null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Invoices', href: route('invoices.index') },
                { title: pageTitle, href: '#' },
            ]}
        >
            <Head title={pageTitle} />

            <form onSubmit={submit} className="space-y-8 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{pageTitle}</h1>
                    <p className="text-muted-foreground text-sm">Saved as a draft. You can mark it as sent or email it afterwards.</p>
                </div>

                <FormSection title="Customer & dates">
                    <div className="grid max-w-5xl gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <FormField
                            label="Customer"
                            required
                            error={errors.contact_id}
                            className="sm:col-span-2 lg:col-span-1"
                            hint={
                                can('customers.create') ? (
                                    <Link href={route('customers.create')} className="underline">
                                        Add a new customer
                                    </Link>
                                ) : undefined
                            }
                        >
                            <NativeSelect
                                id="contact_id"
                                value={data.contact_id}
                                onChange={(e) => onCustomerChange(e.target.value)}
                                required
                                autoFocus={!isEdit}
                            >
                                <option value="">Choose a customer</option>
                                {customers.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.display_name}
                                        {c.gstin ? ` · ${c.gstin}` : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField
                            label="Invoice number"
                            required
                            error={errors.invoice_number}
                            hint={!isEdit && data.invoice_number === nextNumber ? 'Next number in your series. You can type your own.' : undefined}
                        >
                            <Input
                                id="invoice_number"
                                value={data.invoice_number}
                                onChange={(e) => setData('invoice_number', e.target.value)}
                                maxLength={40}
                            />
                        </FormField>
                        <FormField label="Place of supply" required={!overseas} error={errors.place_of_supply_id}>
                            <NativeSelect
                                id="place_of_supply_id"
                                value={data.place_of_supply_id}
                                onChange={(e) => setData('place_of_supply_id', e.target.value)}
                                disabled={overseas}
                            >
                                <option value="">{overseas ? 'Outside India' : 'Choose a state'}</option>
                                {states.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name} ({s.gst_code})
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Invoice date" required error={errors.invoice_date}>
                            <Input id="invoice_date" type="date" value={data.invoice_date} onChange={(e) => onDateChange(e.target.value)} required />
                        </FormField>
                        <FormField label="Payment terms" error={errors.payment_term_id}>
                            <NativeSelect id="payment_term_id" value={data.payment_term_id} onChange={(e) => onTermChange(e.target.value)}>
                                <option value="">Custom</option>
                                {paymentTerms.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Due date" required error={errors.due_date}>
                            <Input
                                id="due_date"
                                type="date"
                                value={data.due_date}
                                min={data.invoice_date}
                                onChange={(e) => setData((prev) => ({ ...prev, due_date: e.target.value, payment_term_id: '' }))}
                                required
                            />
                        </FormField>
                    </div>
                    {taxHint && (
                        <p className="text-muted-foreground flex items-center gap-2 text-sm">
                            <Info className="size-4 shrink-0" /> {taxHint}
                        </p>
                    )}
                </FormSection>

                <FormSection title="Items">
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
                                {data.lines.map((line, i) => (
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
                                                disabled={!settings.charges_tax}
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
                                        <td className="px-3 py-2 pt-4 text-right font-medium tabular-nums">
                                            {formatMoney(totals.lines[i]?.taxable ?? 0)}
                                        </td>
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
                    <InputError message={errors['lines' as keyof typeof errors]} />
                    <Button type="button" variant="outline" size="sm" onClick={() => setData('lines', [...data.lines, emptyLine()])}>
                        <Plus className="size-4" /> Add row
                    </Button>
                </FormSection>

                <div className="grid gap-8 lg:grid-cols-[1fr_360px]">
                    <div className="grid content-start gap-4">
                        <FormField label="Customer notes" error={errors.customer_notes} hint="Printed on the invoice.">
                            <Textarea
                                id="customer_notes"
                                value={data.customer_notes}
                                onChange={(e) => setData('customer_notes', e.target.value)}
                                rows={3}
                            />
                        </FormField>
                        <FormField label="Terms & conditions" error={errors.terms}>
                            <Textarea id="terms" value={data.terms} onChange={(e) => setData('terms', e.target.value)} rows={4} />
                        </FormField>
                    </div>

                    <div className="bg-muted/30 h-fit rounded-lg border p-4 text-sm">
                        <TotalRow label="Sub total" value={totals.subtotal} />
                        {settings.charges_tax &&
                            (interState ? (
                                <TotalRow label="IGST" value={totals.igst} />
                            ) : (
                                <>
                                    <TotalRow label="CGST" value={totals.cgst} />
                                    <TotalRow label="SGST" value={totals.sgst} />
                                </>
                            ))}
                        {settings.round_off && <TotalRow label="Round off" value={totals.roundOff} />}
                        <div className="mt-2 flex justify-between border-t pt-3 text-base font-semibold">
                            <span>Total</span>
                            <span className="tabular-nums">{formatMoney(totals.total)}</span>
                        </div>
                    </div>
                </div>

                <div className="flex items-center gap-3 border-t pt-6">
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {isEdit ? 'Save changes' : 'Save as draft'}
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={isEdit ? route('invoices.show', invoice.id) : route('invoices.index')}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}

function TotalRow({ label, value }: { label: string; value: number }) {
    return (
        <div className="flex justify-between py-1">
            <span className="text-muted-foreground">{label}</span>
            <span className="tabular-nums">{formatMoney(value)}</span>
        </div>
    );
}
