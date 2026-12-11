import { FormField, FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { formatDate, today } from '@/lib/invoice-math';
import { cleanAmount, formatMoney } from '@/lib/money';
import { Head, Link, useForm } from '@inertiajs/react';
import { IndianRupee, LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

interface OpenInvoice {
    id: number;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    total: string;
    balance_due: string;
    display_status: string;
}

interface Customer {
    id: number;
    display_name: string;
    invoices: OpenInvoice[];
}

interface Props {
    customers: Customer[];
    modes: { id: number; name: string }[];
    nextNumber: string;
    preselected: { contact_id: number; invoice_id: number } | null;
}

type FormData = {
    contact_id: string;
    payment_date: string;
    payment_mode_id: string;
    reference: string;
    amount: string;
    notes: string;
    applied: Record<string, string>;
    return_to_invoice: boolean;
};

const toPaise = (v: string) => Math.round((Number(v) || 0) * 100);

export default function PaymentForm({ customers, modes, nextNumber, preselected }: Props) {
    const initial = (): FormData => {
        const base: FormData = {
            contact_id: '',
            payment_date: today(),
            payment_mode_id: modes[0] ? String(modes[0].id) : '',
            reference: '',
            amount: '',
            notes: '',
            applied: {},
            return_to_invoice: false,
        };
        if (!preselected) return base;
        const invoice = customers.find((c) => c.id === preselected.contact_id)?.invoices.find((i) => i.id === preselected.invoice_id);
        if (!invoice) return base;
        const balance = String(Number(invoice.balance_due));
        return { ...base, contact_id: String(preselected.contact_id), amount: balance, applied: { [invoice.id]: balance }, return_to_invoice: true };
    };

    const { data, setData, transform, post, errors, processing } = useForm<FormData>(initial());
    const customer = customers.find((c) => String(c.id) === data.contact_id);
    const invoices = customer?.invoices ?? [];

    const appliedPaise = invoices.reduce((sum, i) => sum + toPaise(data.applied[i.id] ?? ''), 0);
    const difference = toPaise(data.amount) - appliedPaise;

    /** Spread the amount received over the invoices, oldest due first. */
    const autoApply = (amount: string) => {
        let left = toPaise(amount);
        const applied: Record<string, string> = {};
        for (const invoice of invoices) {
            const take = Math.min(left, toPaise(invoice.balance_due));
            if (take > 0) applied[invoice.id] = (take / 100).toFixed(2);
            left -= take;
        }
        setData((prev) => ({ ...prev, amount, applied }));
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        transform((d) => ({
            contact_id: d.contact_id,
            payment_date: d.payment_date,
            payment_mode_id: d.payment_mode_id || null,
            reference: d.reference || null,
            amount: d.amount,
            notes: d.notes || null,
            return_to_invoice: d.return_to_invoice,
            allocations: invoices.map((i) => ({ invoice_id: i.id, amount: d.applied[i.id] || 0 })),
        }));
        post(route('payments.store'));
    };

    // The server only receives (and indexes) rows with an amount above zero.
    const allocationError = (index: number) => {
        if (toPaise(data.applied[invoices[index].id] ?? '') === 0) return undefined;
        const sentIndex = invoices.slice(0, index + 1).filter((i) => toPaise(data.applied[i.id] ?? '') > 0).length - 1;
        return (errors as Record<string, string>)[`allocations.${sentIndex}.amount`];
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Payments received', href: route('payments.index') },
                { title: 'Record payment', href: '#' },
            ]}
        >
            <Head title="Record payment" />

            <form onSubmit={submit} className="max-w-4xl space-y-8 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">Record payment</h1>
                    <p className="text-muted-foreground text-sm">Will be saved as {nextNumber}.</p>
                </div>

                {customers.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <IndianRupee className="text-muted-foreground size-8" />
                        <p className="font-medium">No unpaid invoices</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            Payments are applied to sent invoices. Mark an invoice as sent first.
                        </p>
                        <Button asChild size="sm" variant="outline" className="mt-2">
                            <Link href={route('invoices.index')}>Go to invoices</Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        <FormSection title="Payment details">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <FormField label="Customer" required error={errors.contact_id} className="sm:col-span-2">
                                    <NativeSelect
                                        id="contact_id"
                                        value={data.contact_id}
                                        onChange={(e) => setData((prev) => ({ ...prev, contact_id: e.target.value, applied: {}, amount: '' }))}
                                        required
                                    >
                                        <option value="">Choose a customer</option>
                                        {customers.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.display_name} ({c.invoices.length} unpaid)
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </FormField>
                                <FormField label="Amount received (₹)" required error={errors.amount}>
                                    <Input
                                        id="amount"
                                        inputMode="decimal"
                                        value={data.amount}
                                        onChange={(e) => autoApply(cleanAmount(e.target.value))}
                                        placeholder="0.00"
                                        className="tabular-nums"
                                        disabled={!customer}
                                        required
                                    />
                                </FormField>
                                <FormField label="Payment date" required error={errors.payment_date}>
                                    <Input
                                        id="payment_date"
                                        type="date"
                                        value={data.payment_date}
                                        max={today()}
                                        onChange={(e) => setData('payment_date', e.target.value)}
                                        required
                                    />
                                </FormField>
                                <FormField label="Payment mode" error={errors.payment_mode_id}>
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
                                <FormField label="Reference" error={errors.reference} hint="UTR, cheque number or transaction ID.">
                                    <Input
                                        id="reference"
                                        value={data.reference}
                                        onChange={(e) => setData('reference', e.target.value)}
                                        maxLength={100}
                                    />
                                </FormField>
                            </div>
                        </FormSection>

                        {customer && (
                            <FormSection
                                title="Apply to invoices"
                                description="Typing the amount fills the oldest invoices first. You can change each row."
                            >
                                <div className="overflow-x-auto rounded-lg border">
                                    <table className="w-full text-sm whitespace-nowrap">
                                        <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                            <tr>
                                                <th className="px-4 py-2 font-medium">Invoice</th>
                                                <th className="px-4 py-2 font-medium">Due date</th>
                                                <th className="px-4 py-2 text-right font-medium">Amount</th>
                                                <th className="px-4 py-2 text-right font-medium">Balance due</th>
                                                <th className="w-40 px-4 py-2 text-right font-medium">Payment</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {invoices.map((i, index) => (
                                                <tr key={i.id} className="align-top">
                                                    <td className="px-4 py-2">
                                                        <div className="font-medium">{i.invoice_number}</div>
                                                        <div className="text-muted-foreground text-xs">{formatDate(i.invoice_date)}</div>
                                                    </td>
                                                    <td className="px-4 py-2">
                                                        <div className="flex items-center gap-2">
                                                            {formatDate(i.due_date)}
                                                            {i.display_status === 'overdue' && <InvoiceStatusBadge status="overdue" />}
                                                        </div>
                                                    </td>
                                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(i.total)}</td>
                                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(i.balance_due)}</td>
                                                    <td className="px-4 py-2">
                                                        <Input
                                                            aria-label={`Payment for ${i.invoice_number}`}
                                                            inputMode="decimal"
                                                            value={data.applied[i.id] ?? ''}
                                                            onChange={(e) =>
                                                                setData('applied', { ...data.applied, [i.id]: cleanAmount(e.target.value) })
                                                            }
                                                            placeholder="0.00"
                                                            className="h-9 text-right tabular-nums"
                                                        />
                                                        <InputError message={allocationError(index)} />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                <div className="flex flex-col items-end gap-1 text-sm">
                                    <div>
                                        Applied <span className="font-semibold tabular-nums">{formatMoney(appliedPaise / 100)}</span> of{' '}
                                        <span className="tabular-nums">{formatMoney(toPaise(data.amount) / 100)}</span>
                                    </div>
                                    {data.amount && difference !== 0 && (
                                        <div className="text-red-600">
                                            {difference > 0
                                                ? `${formatMoney(difference / 100)} is not applied to any invoice.`
                                                : `Applied ${formatMoney(-difference / 100)} more than received.`}
                                        </div>
                                    )}
                                    <InputError message={(errors as Record<string, string>).allocations} />
                                </div>
                            </FormSection>
                        )}

                        <FormField label="Notes" error={errors.notes}>
                            <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={2} />
                        </FormField>

                        <div className="flex items-center gap-3 border-t pt-6">
                            <Button type="submit" disabled={processing || !customer}>
                                {processing && <LoaderCircle className="size-4 animate-spin" />}
                                Record payment
                            </Button>
                            <Button variant="ghost" asChild>
                                <Link href={route('payments.index')}>Cancel</Link>
                            </Button>
                        </div>
                    </>
                )}
            </form>
        </AppLayout>
    );
}
