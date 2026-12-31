import { FormField } from '@/components/form-field';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { addDays, calculateInvoice, today } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { FileSpreadsheet, LoaderCircle, Trash2, TriangleAlert } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';

interface OrderLine {
    row: number;
    name: string;
    hsn_sac: string;
    gst_rate: string | null;
    quantity: string;
    quantity_unit: string;
    unit: string;
    rate: string;
    discount_percent: string;
    file_amount: string | null;
    tax_preference: string | null;
    tax_rate_id: number | null;
    is_new: boolean;
}

interface Order {
    file_name: string;
    seller_gstin: string | null;
    reference: string | null;
    date: string | null;
    buyer: string | null;
    contact_id: number | null;
    place_of_supply_id: number | null;
    other_company: boolean;
    already_imported: string | null;
    lines: OrderLine[];
    totals: { subtotal: string | null; tax: string | null; total: string | null };
}

interface Props {
    order: Order | null;
    customers: { id: number; display_name: string; gst_treatment: string; place_of_supply_id: number | null }[];
    taxRates: { id: number; name: string; rate: string }[];
    taxPreferences: Record<string, string>;
    states: { id: number; name: string }[];
    company: { name: string; gstin: string | null; state_id: number; charges_tax: boolean; round_off: boolean };
}

/** `tax` is one select value: "rate:3" for a GST rate, or a preference such as "nil_rated". */
type Line = Omit<OrderLine, 'tax_preference' | 'tax_rate_id'> & { tax: string; accepted: boolean };

interface Details {
    contact_id: string;
    new_customer_name: string;
    place_of_supply_id: string;
    reference: string;
    estimate_date: string;
    expiry_date: string;
}

const NEW_CUSTOMER = 'new';
const VALID_DAYS = 15;
const HSN = /^\d{4}(\d{2}){0,2}$/;
const isDecimal = (value: string, places: number) => new RegExp(`^\\d+(\\.\\d{1,${places}})?$`).test(value);

export default function ImportSalesOrder(props: Props) {
    const { customers, taxRates, taxPreferences, states, company } = props;
    const can = useCan();
    const fileInput = useRef<HTMLInputElement>(null);
    const [order, setOrder] = useState<Order | null>(null);
    const [lines, setLines] = useState<Line[]>([]);
    const [details, setDetails] = useState<Details | null>(null);
    const [addItems, setAddItems] = useState(can('items.create'));
    /** Excel rows to show, fixed when the filter is ticked so a row does not vanish while it is being typed in. */
    const [shownRows, setShownRows] = useState<number[] | null>(null);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const load = (o: Order) => {
        const date = o.date ?? today();
        setOrder(o);
        setLines(
            o.lines.map(({ tax_preference, tax_rate_id, ...l }) => ({
                ...l,
                tax: tax_preference === 'taxable' ? (tax_rate_id ? `rate:${tax_rate_id}` : '') : (tax_preference ?? ''),
                accepted: false,
            })),
        );
        setDetails({
            contact_id: o.contact_id ? String(o.contact_id) : can('customers.create') ? NEW_CUSTOMER : '',
            new_customer_name: o.buyer ?? '',
            place_of_supply_id: String(o.place_of_supply_id ?? company.state_id),
            reference: o.reference ?? '',
            estimate_date: date,
            expiry_date: addDays(date, VALID_DAYS),
        });
        setShownRows(null);
    };

    const upload = (file: File | undefined) => {
        if (!file) return;
        router.post(
            route('estimates.import.preview'),
            { file },
            {
                forceFormData: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onSuccess: (page) => {
                    const next = (page.props as unknown as Props).order;
                    setErrors({});
                    if (next) load(next);
                },
                onError: setErrors,
                onFinish: () => {
                    setBusy(false);
                    if (fileInput.current) fileInput.current.value = '';
                },
            },
        );
    };

    const customer = customers.find((c) => String(c.id) === details?.contact_id);
    const interState =
        customer?.gst_treatment === 'sez' || customer?.gst_treatment === 'overseas' || Number(details?.place_of_supply_id) !== company.state_id;
    const totals = useMemo(() => {
        const percent = (tax: string) => (tax.startsWith('rate:') ? Number(taxRates.find((r) => `rate:${r.id}` === tax)?.rate ?? 0) : 0);
        return calculateInvoice(
            lines.map((l) => ({ ...l, tax_percent: percent(l.tax) })),
            interState,
            company.charges_tax,
            company.round_off,
        );
    }, [lines, taxRates, interState, company]);

    /** What must be fixed, and (separately) an amount that differs from the file, which can be accepted. */
    const checks = lines.map((l, i) => {
        const fix: string[] = [];
        if (!l.name.trim()) fix.push('Enter a name.');
        if (!isDecimal(l.quantity, 3) || Number(l.quantity) <= 0) fix.push('Enter a quantity more than 0.');
        if (!isDecimal(l.rate, 2)) fix.push('Enter a rate with at most 2 decimals.');
        if (!isDecimal(l.discount_percent || '0', 2) || Number(l.discount_percent) > 100)
            fix.push('Discount must be 0 to 100, with at most 2 decimals.');
        if (l.hsn_sac && !HSN.test(l.hsn_sac)) fix.push('HSN must be 4, 6 or 8 digits.');
        if (!l.tax) fix.push(l.gst_rate ? `GST ${l.gst_rate}% is not in your tax rates.` : 'Choose the GST rate.');
        for (const [key, message] of Object.entries(errors)) if (key.startsWith(`lines.${i}.`)) fix.push(message);

        const amount = totals.lines[i].taxable;
        const differs = l.file_amount !== null && Math.abs(amount - Number(l.file_amount)) > 0.02;
        return { fix: [...new Set(fix)], differs, open: fix.length > 0 || (differs && !l.accepted), amount };
    });
    const problems = checks.filter((c) => c.open).length;
    const newItems = new Set(lines.filter((l) => l.is_new).map((l) => l.name.trim().toLowerCase())).size;
    const fileLines = (order?.lines ?? []).reduce((sum, l) => sum + Number(l.file_amount ?? 0), 0);
    const fileSubtotal = order?.totals.subtotal;
    const fileTotalWrong = fileSubtotal != null && Math.abs(fileLines - Number(fileSubtotal)) > 0.05;

    const change = (index: number, patch: Partial<Line>) => {
        // Line errors belong to the values that were sent, so an edit clears them.
        setErrors((all) => Object.fromEntries(Object.entries(all).filter(([key]) => !key.startsWith(`lines.${index}.`))));
        setLines((all) => all.map((l, i) => (i === index ? { ...l, accepted: false, ...patch } : l)));
    };
    const remove = (index: number) => {
        setErrors((all) => Object.fromEntries(Object.entries(all).filter(([key]) => !key.startsWith('lines.'))));
        setLines((all) => all.filter((_, i) => i !== index));
    };
    const set = (patch: Partial<Details>) => setDetails((d) => d && { ...d, ...patch });

    const save = () => {
        if (!details) return;
        const isNew = details.contact_id === NEW_CUSTOMER;
        router.post(
            route('estimates.import.store'),
            {
                ...details,
                contact_id: isNew ? '' : details.contact_id,
                new_customer_name: isNew ? details.new_customer_name : '',
                add_items: addItems,
                lines: lines.map((l) => ({
                    name: l.name,
                    hsn_sac: l.hsn_sac,
                    unit: l.unit,
                    quantity: l.quantity,
                    rate: l.rate,
                    discount_percent: l.discount_percent || '0',
                    tax_preference: l.tax.startsWith('rate:') ? 'taxable' : l.tax,
                    tax_rate_id: l.tax.startsWith('rate:') ? Number(l.tax.slice(5)) : null,
                })),
            },
            { preserveState: 'errors', preserveScroll: 'errors', onStart: () => setBusy(true), onError: setErrors, onFinish: () => setBusy(false) },
        );
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Estimates', href: route('estimates.index') },
                { title: 'Import Excel', href: route('estimates.import.create') },
            ]}
        >
            <Head title="Import Excel" />

            <div className="space-y-6 px-4 py-6">
                <Heading title="Import a sales order from Excel" description="Check every row here first. Nothing is saved until you click Import." />

                <input
                    ref={fileInput}
                    type="file"
                    accept=".xlsx,.xls"
                    className="hidden"
                    aria-label="Excel file"
                    onChange={(e) => upload(e.target.files?.[0])}
                />

                {!order || !details ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <FileSpreadsheet className="text-muted-foreground size-8" />
                        <p className="font-medium">Choose the sales order file</p>
                        <p className="text-muted-foreground max-w-md text-sm">
                            The sheet needs a table with Description of Goods, Quantity and Rate. HSN, GST rate, discount and amount are read too.
                        </p>
                        <Button className="mt-2" onClick={() => fileInput.current?.click()} disabled={busy}>
                            {busy && <LoaderCircle className="size-4 animate-spin" />} Choose Excel file
                        </Button>
                        <InputError message={errors.file} />
                    </div>
                ) : (
                    <>
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm">
                            <span>
                                <span className="font-medium break-all">{order.file_name}</span>
                                <span className="text-muted-foreground">
                                    , {lines.length} of {order.lines.length} rows
                                </span>
                            </span>
                            <Button variant="outline" size="sm" onClick={() => fileInput.current?.click()} disabled={busy}>
                                Choose another file
                            </Button>
                        </div>
                        <InputError message={errors.file} />

                        {order.other_company && (
                            <Notice>
                                This file belongs to GSTIN {order.seller_gstin}, but you are working in {company.name}
                                {company.gstin ? ` (${company.gstin})` : ', which has no GSTIN'}. Switch company first if that is not what you want.
                            </Notice>
                        )}
                        {!company.charges_tax && <Notice>{company.name} has no GSTIN, so no GST will be added to this estimate.</Notice>}
                        {order.already_imported && (
                            <Notice>
                                Estimate {order.already_imported} already has the reference {order.reference}. Importing again makes a second one.
                            </Notice>
                        )}
                        {fileTotalWrong && (
                            <Notice>
                                The rows in the file add up to {formatMoney(fileLines)}, but the file shows {formatMoney(fileSubtotal)} before GST.
                                Check the file with whoever sent it.
                            </Notice>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <FormField label="Customer" required error={errors.contact_id}>
                                <NativeSelect
                                    id="contact_id"
                                    value={details.contact_id}
                                    onChange={(e) => {
                                        const c = customers.find((x) => String(x.id) === e.target.value);
                                        set({
                                            contact_id: e.target.value,
                                            ...(c?.place_of_supply_id ? { place_of_supply_id: String(c.place_of_supply_id) } : {}),
                                        });
                                    }}
                                >
                                    {can('customers.create') ? (
                                        <option value={NEW_CUSTOMER}>Add a new customer</option>
                                    ) : (
                                        <option value="">Choose a customer</option>
                                    )}
                                    {customers.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.display_name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            {details.contact_id === NEW_CUSTOMER && (
                                <FormField label="New customer name" required error={errors.new_customer_name}>
                                    <Input
                                        id="new_customer_name"
                                        value={details.new_customer_name}
                                        maxLength={150}
                                        onChange={(e) => set({ new_customer_name: e.target.value })}
                                    />
                                </FormField>
                            )}
                            <FormField label="Place of supply" required error={errors.place_of_supply_id}>
                                <NativeSelect
                                    id="place_of_supply_id"
                                    value={details.place_of_supply_id}
                                    onChange={(e) => set({ place_of_supply_id: e.target.value })}
                                >
                                    {states.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            <FormField label="Reference" error={errors.reference}>
                                <Input id="reference" value={details.reference} maxLength={60} onChange={(e) => set({ reference: e.target.value })} />
                            </FormField>
                            <FormField label="Estimate date" required error={errors.estimate_date}>
                                <Input
                                    id="estimate_date"
                                    type="date"
                                    value={details.estimate_date}
                                    onChange={(e) => set({ estimate_date: e.target.value })}
                                />
                            </FormField>
                            <FormField label="Valid until" required error={errors.expiry_date}>
                                <Input
                                    id="expiry_date"
                                    type="date"
                                    value={details.expiry_date}
                                    onChange={(e) => set({ expiry_date: e.target.value })}
                                />
                            </FormField>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <p
                                className={cn(
                                    'text-sm font-medium',
                                    problems > 0 ? 'text-red-700 dark:text-red-400' : 'text-green-700 dark:text-green-400',
                                )}
                            >
                                {problems > 0 ? `${problems} ${problems === 1 ? 'row needs' : 'rows need'} checking` : 'All rows are ready'}
                            </p>
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="only_problems"
                                    checked={shownRows !== null}
                                    onCheckedChange={(v) =>
                                        setShownRows(v === true ? lines.filter((_, i) => checks[i].open).map((l) => l.row) : null)
                                    }
                                />
                                <Label htmlFor="only_problems">Show only rows to check</Label>
                            </div>
                        </div>
                        <InputError message={errors.lines} />

                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full min-w-[920px] text-sm">
                                <thead className="bg-muted/50 text-muted-foreground text-left text-xs">
                                    <tr>
                                        <th className="px-3 py-3 font-medium">Excel row</th>
                                        <th className="px-2 py-3 font-medium">Item</th>
                                        <th className="px-2 py-3 font-medium">HSN</th>
                                        <th className="px-2 py-3 font-medium">Qty</th>
                                        <th className="px-2 py-3 font-medium">Unit</th>
                                        <th className="px-2 py-3 font-medium">Rate</th>
                                        <th className="px-2 py-3 font-medium">Disc. %</th>
                                        <th className="px-2 py-3 font-medium">GST</th>
                                        <th className="px-2 py-3 text-right font-medium">Before GST</th>
                                        <th className="w-10 px-2 py-3" />
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {lines.map((l, i) => {
                                        const check = checks[i];
                                        if (shownRows && !shownRows.includes(l.row)) return null;
                                        const text = (
                                            field: 'name' | 'hsn_sac' | 'quantity' | 'unit' | 'rate' | 'discount_percent',
                                            label: string,
                                            className: string,
                                        ) => (
                                            <td className="px-2 py-2">
                                                <Input
                                                    value={l[field]}
                                                    aria-label={`${label}, row ${l.row}`}
                                                    className={cn('h-8', className)}
                                                    onChange={(e) => change(i, { [field]: e.target.value })}
                                                />
                                            </td>
                                        );
                                        return (
                                            <tr key={l.row} className={cn('align-top', check.open && 'bg-red-50 dark:bg-red-950/30')}>
                                                <td className="text-muted-foreground px-3 py-3 tabular-nums">{l.row}</td>
                                                <td className="min-w-56 px-2 py-2">
                                                    <Input
                                                        value={l.name}
                                                        aria-label={`Item, row ${l.row}`}
                                                        className="h-8"
                                                        maxLength={150}
                                                        onChange={(e) => change(i, { name: e.target.value })}
                                                    />
                                                    {check.fix.map((message) => (
                                                        <p key={message} className="mt-1 text-xs text-red-700 dark:text-red-400">
                                                            {message}
                                                        </p>
                                                    ))}
                                                    {check.differs && (
                                                        <div className="mt-1 text-xs">
                                                            <span className={l.accepted ? 'text-muted-foreground' : 'text-red-700 dark:text-red-400'}>
                                                                Quantity × rate gives {formatMoney(check.amount)}, the file says{' '}
                                                                {formatMoney(l.file_amount)}.
                                                            </span>{' '}
                                                            {l.accepted ? (
                                                                <span className="font-medium">Using {formatMoney(check.amount)}.</span>
                                                            ) : (
                                                                <button
                                                                    type="button"
                                                                    className="font-medium underline underline-offset-2"
                                                                    onClick={() => change(i, { accepted: true })}
                                                                >
                                                                    Use {formatMoney(check.amount)}
                                                                </button>
                                                            )}
                                                        </div>
                                                    )}
                                                </td>
                                                {text('hsn_sac', 'HSN', 'w-24')}
                                                {text('quantity', 'Quantity', 'w-20 text-right')}
                                                {text('unit', 'Unit', 'w-16')}
                                                {text('rate', 'Rate', 'w-20 text-right')}
                                                {text('discount_percent', 'Discount', 'w-16 text-right')}
                                                <td className="px-2 py-2">
                                                    <NativeSelect
                                                        className="h-8 w-28 py-1"
                                                        value={l.tax}
                                                        aria-label={`GST, row ${l.row}`}
                                                        onChange={(e) => change(i, { tax: e.target.value, accepted: l.accepted })}
                                                    >
                                                        <option value="">Choose</option>
                                                        {taxRates.map((r) => (
                                                            <option key={r.id} value={`rate:${r.id}`}>
                                                                {r.name}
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
                                                </td>
                                                <td className="px-2 py-3 text-right tabular-nums">{formatMoney(check.amount)}</td>
                                                <td className="px-2 py-2">
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        className="size-8"
                                                        aria-label={`Leave out row ${l.row}`}
                                                        onClick={() => remove(i)}
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
                            {can('items.create') ? (
                                <div className="flex items-start gap-2">
                                    <Checkbox id="add_items" checked={addItems} onCheckedChange={(v) => setAddItems(v === true)} />
                                    <div>
                                        <Label htmlFor="add_items">Add {newItems} new products to Items</Label>
                                        <p className="text-muted-foreground mt-1 text-xs">
                                            Items you already have are linked by name and not changed.
                                        </p>
                                    </div>
                                </div>
                            ) : (
                                <span />
                            )}

                            <table className="w-full text-sm tabular-nums lg:w-96">
                                <thead className="text-muted-foreground text-xs">
                                    <tr>
                                        <td />
                                        <th className="py-1 text-right font-medium">In the file</th>
                                        <th className="py-1 text-right font-medium">KhataFlow</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <TotalRow label="Before GST" file={order.totals.subtotal} value={totals.subtotal} />
                                    <TotalRow label="GST" file={order.totals.tax} value={totals.cgst + totals.sgst + totals.igst} />
                                    {totals.roundOff !== 0 && <TotalRow label="Round off" file={null} value={totals.roundOff} />}
                                    <TotalRow label="Total" file={order.totals.total} value={totals.total} strong />
                                </tbody>
                            </table>
                        </div>

                        <div className="flex flex-wrap items-center gap-3 border-t pt-4">
                            <Button onClick={save} disabled={busy || problems > 0 || lines.length === 0}>
                                {busy && <LoaderCircle className="size-4 animate-spin" />} Import as draft estimate
                            </Button>
                            <Button variant="ghost" asChild>
                                <Link href={route('estimates.index')}>Cancel</Link>
                            </Button>
                            {problems > 0 && <p className="text-muted-foreground text-sm">Correct or leave out the red rows first.</p>}
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

function Notice({ children }: { children: React.ReactNode }) {
    return (
        <div className="flex gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
            <TriangleAlert className="mt-0.5 size-4 shrink-0" />
            <p>{children}</p>
        </div>
    );
}

function TotalRow({ label, file, value, strong }: { label: string; file: string | null; value: number; strong?: boolean }) {
    return (
        <tr className={cn(strong && 'border-t font-semibold')}>
            <th className={cn('py-1.5 text-left', strong ? 'font-semibold' : 'font-normal')}>{label}</th>
            <td className="text-muted-foreground py-1.5 text-right">{file === null ? '' : formatMoney(file)}</td>
            <td className="py-1.5 text-right">{formatMoney(value)}</td>
        </tr>
    );
}
