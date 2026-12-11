import { FormField, FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import {
    type EditorLine,
    type SavedLine,
    type TaxRateOption,
    LineItemsTable,
    TotalsBox,
    lineErrorLookup,
    lineFromSaved,
    linesForMath,
    linesForSubmit,
} from '@/components/line-items-editor';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { calculateInvoice, formatDate, today } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { Head, Link, useForm } from '@inertiajs/react';
import { Info, LoaderCircle } from 'lucide-react';
import { FormEventHandler, useMemo, useRef } from 'react';

interface Props {
    invoice: {
        id: number;
        invoice_number: string;
        invoice_date: string;
        customer_name: string;
        customer_gstin: string | null;
        total: string;
        balance_due: string;
        is_inter_state: boolean;
        charges_tax: boolean;
        items: SavedLine[];
    };
    taxRates: TaxRateOption[];
    defaultTaxRateId: number | null;
    taxPreferences: Record<string, string>;
    reasons: Record<string, string>;
    nextNumber: string;
    roundOff: boolean;
}

type FormData = {
    invoice_id: number;
    credit_note_date: string;
    reason: string;
    customer_notes: string;
    lines: EditorLine[];
};

export default function CreditNoteForm({ invoice, taxRates, defaultTaxRateId, taxPreferences, reasons, nextNumber, roundOff }: Props) {
    const { data, setData, transform, post, errors, processing } = useForm<FormData>({
        invoice_id: invoice.id,
        credit_note_date: today(),
        reason: '',
        customer_notes: '',
        // Start from the invoice's lines; the user lowers quantities or removes what is not being credited.
        lines: invoice.items.map((l) => lineFromSaved(l, taxRates)),
    });
    const errorLookup = useRef<ReturnType<typeof lineErrorLookup> | null>(null);

    const totals = useMemo(
        () => calculateInvoice(linesForMath(data.lines, taxRates), invoice.is_inter_state, invoice.charges_tax, roundOff),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [data.lines],
    );
    const overBalance = Number(totals.total) > Number(invoice.balance_due);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        errorLookup.current = lineErrorLookup(data.lines);
        transform((d) => ({ ...d, lines: linesForSubmit(d.lines) }));
        post(route('credit-notes.store'), { preserveScroll: true });
    };

    const lineError = (i: number, field: string) => errorLookup.current?.(errors as Record<string, string>)(i, field);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Credit notes', href: route('credit-notes.index') },
                { title: 'New credit note', href: '#' },
            ]}
        >
            <Head title="New credit note" />

            <form onSubmit={submit} className="space-y-8 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">New credit note</h1>
                    <p className="text-muted-foreground text-sm">
                        Will be issued as {nextNumber} and taken off what {invoice.customer_name} owes on {invoice.invoice_number}.
                    </p>
                </div>

                <div className="bg-muted/40 grid max-w-3xl gap-x-8 gap-y-1 rounded-lg border px-4 py-3 text-sm sm:grid-cols-[auto_1fr]">
                    <span className="text-muted-foreground">Invoice</span>
                    <span>
                        <Link href={route('invoices.show', invoice.id)} className="font-medium underline">
                            {invoice.invoice_number}
                        </Link>{' '}
                        · {formatDate(invoice.invoice_date)}
                    </span>
                    <span className="text-muted-foreground">Customer</span>
                    <span>
                        {invoice.customer_name}
                        {invoice.customer_gstin ? ` · ${invoice.customer_gstin}` : ''}
                    </span>
                    <span className="text-muted-foreground">Invoice total</span>
                    <span className="tabular-nums">{formatMoney(invoice.total)}</span>
                    <span className="text-muted-foreground">Balance due now</span>
                    <span className="font-semibold tabular-nums">{formatMoney(invoice.balance_due)}</span>
                </div>
                <InputError message={errors.invoice_id} />

                <FormSection title="Credit details">
                    <div className="grid max-w-3xl gap-4 sm:grid-cols-2">
                        <FormField label="Credit note date" required error={errors.credit_note_date}>
                            <Input
                                id="credit_note_date"
                                type="date"
                                value={data.credit_note_date}
                                min={invoice.invoice_date}
                                max={today()}
                                onChange={(e) => setData('credit_note_date', e.target.value)}
                                required
                            />
                        </FormField>
                        <FormField label="Reason" required error={errors.reason}>
                            <NativeSelect id="reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} required>
                                <option value="">Choose a reason</option>
                                {Object.entries(reasons).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    </div>
                    <p className="text-muted-foreground flex items-center gap-2 text-sm">
                        <Info className="size-4 shrink-0" />
                        {invoice.charges_tax
                            ? `GST is reversed the same way the invoice charged it (${invoice.is_inter_state ? 'IGST' : 'CGST + SGST'}).`
                            : 'The invoice was a bill of supply, so no GST is reversed.'}
                    </p>
                </FormSection>

                <FormSection
                    title="What is being credited"
                    description="Copied from the invoice. Lower the quantities or rates, or remove lines that are not being credited."
                >
                    <LineItemsTable
                        lines={data.lines}
                        setLines={(update) => setData((prev) => ({ ...prev, lines: update(prev.lines) }))}
                        items={[]}
                        taxRates={taxRates}
                        taxPreferences={taxPreferences}
                        defaultTaxRateId={defaultTaxRateId}
                        chargesTax={invoice.charges_tax}
                        interState={invoice.is_inter_state}
                        totals={totals}
                        lineError={lineError}
                        error={errors['lines' as keyof typeof errors]}
                    />
                </FormSection>

                <div className="grid gap-8 lg:grid-cols-[1fr_360px]">
                    <FormField label="Notes for the customer" error={errors.customer_notes} hint="Printed on the credit note.">
                        <Textarea
                            id="customer_notes"
                            value={data.customer_notes}
                            onChange={(e) => setData('customer_notes', e.target.value)}
                            rows={3}
                        />
                    </FormField>
                    <TotalsBox totals={totals} chargesTax={invoice.charges_tax} interState={invoice.is_inter_state} roundOff={roundOff}>
                        {overBalance && (
                            <p className="mt-2 text-sm text-red-600 dark:text-red-400">
                                More than the {formatMoney(invoice.balance_due)} still owed on this invoice.
                            </p>
                        )}
                    </TotalsBox>
                </div>

                <div className="flex items-center gap-3 border-t pt-6">
                    <Button type="submit" disabled={processing || overBalance}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Issue credit note
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={route('invoices.show', invoice.id)}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
