import { FormField, FormSection } from '@/components/form-field';
import {
    type CatalogItem,
    type EditorLine,
    type SavedLine,
    LineItemsTable,
    TotalsBox,
    lineErrorLookup,
    lineFromSaved,
    linesForMath,
    linesForSubmit,
    newLine,
} from '@/components/line-items-editor';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { addDays, calculateInvoice, today } from '@/lib/invoice-math';
import { type PaymentTerm, type State } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Info, LoaderCircle } from 'lucide-react';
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

type FormData = {
    contact_id: string;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    payment_term_id: string;
    place_of_supply_id: string;
    customer_notes: string;
    terms: string;
    lines: EditorLine[];
};

const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

export default function InvoiceForm(props: Props) {
    const { invoice, customers, items, taxRates, defaultTaxRateId, paymentTerms, states, taxPreferences, settings, nextNumber } = props;
    const can = useCan();
    const isEdit = invoice !== null;
    const pageTitle = isEdit ? `Edit ${invoice.invoice_number}` : 'New invoice';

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
                lines: invoice.items.map((l) => lineFromSaved(l, taxRates)),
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
            lines: [newLine(defaultTaxRateId)],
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
    const errorLookup = useRef<ReturnType<typeof lineErrorLookup> | null>(null);

    const customer = customers.find((c) => String(c.id) === data.contact_id);
    const overseas = customer?.gst_treatment === 'overseas';
    const interState =
        overseas || customer?.gst_treatment === 'sez' || (data.place_of_supply_id !== '' && Number(data.place_of_supply_id) !== settings.state_id);
    const companyState = states.find((s) => s.id === settings.state_id);

    const totals = useMemo(
        () => calculateInvoice(linesForMath(data.lines, taxRates), interState, settings.charges_tax, settings.round_off),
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

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        errorLookup.current = lineErrorLookup(data.lines);

        transform((d) => ({
            ...d,
            auto_number: !isEdit && d.invoice_number === nextNumber,
            lines: linesForSubmit(d.lines),
        }));

        if (isEdit) put(route('invoices.update', invoice.id), { preserveScroll: true });
        else post(route('invoices.store'), { preserveScroll: true });
    };

    const lineError = (i: number, field: string) => errorLookup.current?.(errors as Record<string, string>)(i, field);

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
                    <LineItemsTable
                        lines={data.lines}
                        setLines={(update) => setData((prev) => ({ ...prev, lines: update(prev.lines) }))}
                        items={items}
                        taxRates={taxRates}
                        taxPreferences={taxPreferences}
                        defaultTaxRateId={defaultTaxRateId}
                        chargesTax={settings.charges_tax}
                        interState={interState}
                        totals={totals}
                        lineError={lineError}
                        error={errors['lines' as keyof typeof errors]}
                    />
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

                    <TotalsBox totals={totals} chargesTax={settings.charges_tax} interState={interState} roundOff={settings.round_off} />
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
