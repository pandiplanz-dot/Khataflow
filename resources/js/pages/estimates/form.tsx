import { FormField, FormSection } from '@/components/form-field';
import {
    type CatalogItem,
    type EditorLine,
    type SavedLine,
    type TaxRateOption,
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
import { type State } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Info, LoaderCircle } from 'lucide-react';
import { FormEventHandler, useMemo, useRef } from 'react';

interface Customer {
    id: number;
    display_name: string;
    gstin: string | null;
    gst_treatment: string;
    place_of_supply_id: number | null;
}

interface SavedEstimate {
    id: number;
    contact_id: number;
    estimate_number: string;
    reference: string | null;
    estimate_date: string;
    expiry_date: string;
    place_of_supply_id: number | null;
    customer_notes: string | null;
    terms: string | null;
    items: SavedLine[];
}

interface Props {
    estimate: SavedEstimate | null;
    customers: Customer[];
    items: CatalogItem[];
    taxRates: TaxRateOption[];
    defaultTaxRateId: number | null;
    states: State[];
    taxPreferences: Record<string, string>;
    settings: { state_id: number; charges_tax: boolean; round_off: boolean; terms: string | null; notes: string | null };
    nextNumber?: string;
    preselectedCustomerId?: number | null;
}

type FormData = {
    contact_id: string;
    reference: string;
    estimate_date: string;
    expiry_date: string;
    place_of_supply_id: string;
    customer_notes: string;
    terms: string;
    lines: EditorLine[];
};

/** How long a new estimate stays valid by default. */
const VALID_DAYS = 15;
const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

export default function EstimateForm(props: Props) {
    const { estimate, customers, items, taxRates, defaultTaxRateId, states, taxPreferences, settings, nextNumber } = props;
    const can = useCan();
    const isEdit = estimate !== null;
    const pageTitle = isEdit ? `Edit ${estimate.estimate_number}` : 'New estimate';

    const customerDefaults = (c: Customer) => ({
        contact_id: String(c.id),
        place_of_supply_id: c.gst_treatment === 'overseas' ? '' : str(c.place_of_supply_id),
    });

    const initial = (): FormData => {
        if (estimate) {
            return {
                contact_id: String(estimate.contact_id),
                reference: str(estimate.reference),
                estimate_date: estimate.estimate_date,
                expiry_date: estimate.expiry_date,
                place_of_supply_id: str(estimate.place_of_supply_id),
                customer_notes: str(estimate.customer_notes),
                terms: str(estimate.terms),
                lines: estimate.items.map((l) => lineFromSaved(l, taxRates)),
            };
        }
        const date = today();
        const base: FormData = {
            contact_id: '',
            reference: '',
            estimate_date: date,
            expiry_date: addDays(date, VALID_DAYS),
            place_of_supply_id: '',
            customer_notes: str(settings.notes),
            terms: str(settings.terms),
            lines: [newLine(defaultTaxRateId)],
        };
        const pre = customers.find((c) => c.id === props.preselectedCustomerId);
        return pre ? { ...base, ...customerDefaults(pre) } : base;
    };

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
        setData((prev) => ({ ...prev, contact_id: id, ...(c ? customerDefaults(c) : {}) }));
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        errorLookup.current = lineErrorLookup(data.lines);
        transform((d) => ({ ...d, lines: linesForSubmit(d.lines) }));

        if (isEdit) put(route('estimates.update', estimate.id), { preserveScroll: true });
        else post(route('estimates.store'), { preserveScroll: true });
    };

    const lineError = (i: number, field: string) => errorLookup.current?.(errors as Record<string, string>)(i, field);

    const taxHint = !customer
        ? null
        : !settings.charges_tax
          ? 'Your company has no GSTIN, so no GST is added.'
          : overseas || customer.gst_treatment === 'sez'
            ? 'IGST applies to this customer.'
            : data.place_of_supply_id
              ? interState
                  ? `Supply outside ${companyState?.name ?? 'your state'}: IGST applies.`
                  : `Supply within ${companyState?.name ?? 'your state'}: CGST + SGST apply.`
              : null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Estimates', href: route('estimates.index') },
                { title: pageTitle, href: '#' },
            ]}
        >
            <Head title={pageTitle} />

            <form onSubmit={submit} className="space-y-8 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{pageTitle}</h1>
                    <p className="text-muted-foreground text-sm">
                        {isEdit
                            ? 'Changes apply to this estimate only.'
                            : `Will be saved as ${nextNumber}. Once accepted, convert it into an invoice.`}
                    </p>
                </div>

                <FormSection title="Customer & validity">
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
                        <FormField label="Reference" error={errors.reference} hint="The customer’s enquiry or RFQ number.">
                            <Input id="reference" value={data.reference} onChange={(e) => setData('reference', e.target.value)} maxLength={60} />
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
                        <FormField label="Estimate date" required error={errors.estimate_date}>
                            <Input
                                id="estimate_date"
                                type="date"
                                value={data.estimate_date}
                                onChange={(e) =>
                                    setData((prev) => ({
                                        ...prev,
                                        estimate_date: e.target.value,
                                        expiry_date: e.target.value ? addDays(e.target.value, VALID_DAYS) : prev.expiry_date,
                                    }))
                                }
                                required
                            />
                        </FormField>
                        <FormField label="Valid until" required error={errors.expiry_date}>
                            <Input
                                id="expiry_date"
                                type="date"
                                value={data.expiry_date}
                                min={data.estimate_date}
                                onChange={(e) => setData('expiry_date', e.target.value)}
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
                        <FormField label="Customer notes" error={errors.customer_notes} hint="Printed on the estimate.">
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
                        <Link href={isEdit ? route('estimates.show', estimate.id) : route('estimates.index')}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
