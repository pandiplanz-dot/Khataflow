import { FormField, FormSection } from '@/components/form-field';
import { TotalRow } from '@/components/line-items-editor';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { calculateExpense, today } from '@/lib/invoice-math';
import { cleanAmount, formatMoney, formatPercent } from '@/lib/money';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Paperclip } from 'lucide-react';
import { FormEventHandler } from 'react';

interface Vendor {
    id: number;
    display_name: string;
    gst_treatment: string;
    place_of_supply_id: number | null;
}

interface SavedExpense {
    id: number;
    expense_date: string;
    expense_category_id: number;
    contact_id: number | null;
    payment_mode_id: number | null;
    reference: string | null;
    hsn_sac: string | null;
    amount_includes_tax: boolean;
    tax_rate_id: number | null;
    amount: string;
    notes: string | null;
    receipt_name: string | null;
    has_receipt: boolean;
}

interface Props {
    expense: SavedExpense | null;
    categories: { id: number; name: string }[];
    vendors: Vendor[];
    modes: { id: number; name: string }[];
    taxRates: { id: number; name: string; rate: string }[];
    settings: { state_id: number };
}

type FormData = {
    expense_date: string;
    expense_category_id: string;
    amount: string;
    tax_rate_id: string;
    amount_includes_tax: boolean;
    contact_id: string;
    payment_mode_id: string;
    reference: string;
    hsn_sac: string;
    notes: string;
    receipt: File | null;
    remove_receipt: boolean;
};

const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

export default function ExpenseForm({ expense, categories, vendors, modes, taxRates, settings }: Props) {
    const can = useCan();
    const isEdit = expense !== null;
    const pageTitle = isEdit ? 'Edit expense' : 'Record expense';

    const { data, setData, transform, post, errors, processing, progress } = useForm<FormData>({
        expense_date: expense?.expense_date ?? today(),
        expense_category_id: str(expense?.expense_category_id),
        amount: expense ? String(Number(expense.amount)) : '',
        tax_rate_id: str(expense?.tax_rate_id),
        amount_includes_tax: expense?.amount_includes_tax ?? true,
        contact_id: str(expense?.contact_id),
        payment_mode_id: expense ? str(expense.payment_mode_id) : modes[0] ? String(modes[0].id) : '',
        reference: str(expense?.reference),
        hsn_sac: str(expense?.hsn_sac),
        notes: str(expense?.notes),
        receipt: null,
        remove_receipt: false,
    });

    const vendor = vendors.find((v) => String(v.id) === data.contact_id);
    const interState =
        !!vendor && (vendor.gst_treatment === 'overseas' || (vendor.place_of_supply_id !== null && vendor.place_of_supply_id !== settings.state_id));
    const percent = Number(taxRates.find((r) => String(r.id) === data.tax_rate_id)?.rate ?? 0);
    const split = calculateExpense(data.amount, percent, data.amount_includes_tax, interState);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        // Files cannot travel in a PUT, so an update is a POST that Laravel reads as PUT.
        transform((d) => ({ ...d, ...(isEdit ? { _method: 'put' } : {}) }));
        if (isEdit) post(route('expenses.update', expense.id), { preserveScroll: true });
        else post(route('expenses.store'), { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Expenses', href: route('expenses.index') },
                { title: pageTitle, href: '#' },
            ]}
        >
            <Head title={pageTitle} />

            <form onSubmit={submit} className="max-w-4xl space-y-8 px-4 py-6">
                <h1 className="text-xl font-semibold tracking-tight">{pageTitle}</h1>

                <FormSection title="What was paid">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            label="Category"
                            required
                            error={errors.expense_category_id}
                            hint={
                                can('company.manage') ? (
                                    <Link href={route('expense-categories.index')} className="underline">
                                        Manage categories
                                    </Link>
                                ) : undefined
                            }
                        >
                            <NativeSelect
                                id="expense_category_id"
                                value={data.expense_category_id}
                                onChange={(e) => setData('expense_category_id', e.target.value)}
                                required
                                autoFocus={!isEdit}
                            >
                                <option value="">Choose a category</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Date" required error={errors.expense_date}>
                            <Input
                                id="expense_date"
                                type="date"
                                value={data.expense_date}
                                max={today()}
                                onChange={(e) => setData('expense_date', e.target.value)}
                                required
                            />
                        </FormField>
                        <FormField label="Amount (₹)" required error={errors.amount}>
                            <Input
                                id="amount"
                                inputMode="decimal"
                                value={data.amount}
                                onChange={(e) => setData('amount', cleanAmount(e.target.value))}
                                placeholder="0.00"
                                className="tabular-nums"
                                required
                            />
                        </FormField>
                        <FormField label="GST rate" error={errors.tax_rate_id} hint="Leave as “No GST” if the receipt shows none.">
                            <NativeSelect id="tax_rate_id" value={data.tax_rate_id} onChange={(e) => setData('tax_rate_id', e.target.value)}>
                                <option value="">No GST</option>
                                {taxRates.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {interState ? 'IGST' : 'GST'} {formatPercent(r.rate)}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        {data.tax_rate_id && (
                            <div className="flex items-center gap-2 sm:col-span-2">
                                <Checkbox
                                    id="amount_includes_tax"
                                    checked={data.amount_includes_tax}
                                    onCheckedChange={(v) => setData('amount_includes_tax', v === true)}
                                />
                                <Label htmlFor="amount_includes_tax" className="font-normal">
                                    The amount includes GST
                                </Label>
                            </div>
                        )}
                    </div>
                </FormSection>

                <FormSection title="Paid to and how">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Vendor" error={errors.contact_id} hint="Optional. Their state decides CGST + SGST or IGST.">
                            <NativeSelect id="contact_id" value={data.contact_id} onChange={(e) => setData('contact_id', e.target.value)}>
                                <option value="">No vendor</option>
                                {vendors.map((v) => (
                                    <option key={v.id} value={v.id}>
                                        {v.display_name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Paid through" error={errors.payment_mode_id}>
                            <NativeSelect
                                id="payment_mode_id"
                                value={data.payment_mode_id}
                                onChange={(e) => setData('payment_mode_id', e.target.value)}
                            >
                                <option value="">Not specified</option>
                                {modes.map((m) => (
                                    <option key={m.id} value={m.id}>
                                        {m.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Reference" error={errors.reference} hint="Receipt or transaction number.">
                            <Input id="reference" value={data.reference} onChange={(e) => setData('reference', e.target.value)} maxLength={100} />
                        </FormField>
                        <FormField label="HSN/SAC" error={errors.hsn_sac}>
                            <Input
                                id="hsn_sac"
                                inputMode="numeric"
                                value={data.hsn_sac}
                                onChange={(e) => setData('hsn_sac', e.target.value.replace(/\D/g, '').slice(0, 8))}
                                className="font-mono"
                            />
                        </FormField>
                    </div>
                </FormSection>

                <div className="grid gap-8 sm:grid-cols-[1fr_300px]">
                    <div className="grid content-start gap-4">
                        <FormField label="Notes" error={errors.notes}>
                            <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={3} />
                        </FormField>
                        <FormField label="Receipt" error={errors.receipt} hint="PDF, JPG, PNG or WebP, up to 5 MB.">
                            <Input
                                id="receipt"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                                onChange={(e) => setData((prev) => ({ ...prev, receipt: e.target.files?.[0] ?? null, remove_receipt: false }))}
                            />
                            {progress && <progress value={progress.percentage} max="100" className="w-full" />}
                            {isEdit && expense.has_receipt && !data.receipt && (
                                <div className="flex flex-wrap items-center gap-3 text-sm">
                                    <a
                                        href={route('expenses.receipt', expense.id)}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1 underline"
                                    >
                                        <Paperclip className="size-4" /> {expense.receipt_name}
                                    </a>
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id="remove_receipt"
                                            checked={data.remove_receipt}
                                            onCheckedChange={(v) => setData('remove_receipt', v === true)}
                                        />
                                        <Label htmlFor="remove_receipt" className="font-normal">
                                            Remove it
                                        </Label>
                                    </div>
                                </div>
                            )}
                        </FormField>
                    </div>

                    <div className="bg-muted/30 h-fit rounded-lg border p-4 text-sm">
                        <TotalRow label="Before GST" value={split.taxable} />
                        {interState ? (
                            <TotalRow label="IGST" value={split.igst} />
                        ) : (
                            <>
                                <TotalRow label="CGST" value={split.cgst} />
                                <TotalRow label="SGST" value={split.sgst} />
                            </>
                        )}
                        <div className="mt-2 flex justify-between border-t pt-3 text-base font-semibold">
                            <span>Total paid</span>
                            <span className="tabular-nums">{formatMoney(split.total)}</span>
                        </div>
                    </div>
                </div>

                <div className="flex items-center gap-3 border-t pt-6">
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {isEdit ? 'Save changes' : 'Save expense'}
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={route('expenses.index')}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
