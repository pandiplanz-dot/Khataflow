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
import AppLayout from '@/layouts/app-layout';
import { calculateInvoice, formatDate, today } from '@/lib/invoice-math';
import { type PaymentTerm, type State } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Info, LoaderCircle } from 'lucide-react';
import { FormEventHandler, useMemo, useRef } from 'react';

interface Customer {
    id: number;
    display_name: string;
    gstin: string | null;
    gst_treatment: string;
    place_of_supply_id: number | null;
    payment_term_id: number | null;
    email: string | null;
}

interface SavedProfile {
    id: number;
    profile_name: string;
    contact_id: number;
    repeat_every: number;
    repeat_unit: string;
    start_date: string;
    end_date: string | null;
    after_create: string;
    payment_term_id: number | null;
    place_of_supply_id: number | null;
    customer_notes: string | null;
    terms: string | null;
    occurrences: number;
    items: SavedLine[];
}

interface Props {
    profile: SavedProfile | null;
    units: Record<string, string>;
    afterCreate: Record<string, string>;
    preselectedCustomerId: number | null;
    customers: Customer[];
    items: CatalogItem[];
    taxRates: { id: number; name: string; rate: string }[];
    defaultTaxRateId: number | null;
    paymentTerms: PaymentTerm[];
    states: State[];
    taxPreferences: Record<string, string>;
    settings: { state_id: number; charges_tax: boolean; round_off: boolean; terms: string | null; notes: string | null };
}

type FormData = {
    profile_name: string;
    contact_id: string;
    repeat_every: string;
    repeat_unit: string;
    start_date: string;
    end_date: string;
    after_create: string;
    payment_term_id: string;
    place_of_supply_id: string;
    customer_notes: string;
    terms: string;
    lines: EditorLine[];
};

const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

export default function RecurringForm(props: Props) {
    const { profile, units, afterCreate, customers, items, taxRates, defaultTaxRateId, paymentTerms, states, taxPreferences, settings } = props;
    const isEdit = profile !== null;
    const pageTitle = isEdit ? `Edit ${profile.profile_name}` : 'New recurring invoice';

    const initial = (): FormData => {
        if (profile) {
            return {
                profile_name: profile.profile_name,
                contact_id: String(profile.contact_id),
                repeat_every: String(profile.repeat_every),
                repeat_unit: profile.repeat_unit,
                start_date: profile.start_date,
                end_date: str(profile.end_date),
                after_create: profile.after_create,
                payment_term_id: str(profile.payment_term_id),
                place_of_supply_id: str(profile.place_of_supply_id),
                customer_notes: str(profile.customer_notes),
                terms: str(profile.terms),
                lines: profile.items.map((l) => lineFromSaved(l, taxRates)),
            };
        }
        const base: FormData = {
            profile_name: '',
            contact_id: '',
            repeat_every: '1',
            repeat_unit: 'month',
            start_date: today(),
            end_date: '',
            after_create: 'draft',
            payment_term_id: '',
            place_of_supply_id: '',
            customer_notes: str(settings.notes),
            terms: str(settings.terms),
            lines: [newLine(defaultTaxRateId)],
        };
        const pre = customers.find((c) => c.id === props.preselectedCustomerId);
        return pre ? { ...base, ...customerDefaults(pre) } : base;
    };

    function customerDefaults(c: Customer) {
        return {
            contact_id: String(c.id),
            place_of_supply_id: c.gst_treatment === 'overseas' ? '' : str(c.place_of_supply_id),
            payment_term_id: str(c.payment_term_id),
        };
    }

    const { data, setData, transform, post, put, errors, processing } = useForm<FormData>(initial());
    const errorLookup = useRef<ReturnType<typeof lineErrorLookup> | null>(null);

    const customer = customers.find((c) => String(c.id) === data.contact_id);
    const overseas = customer?.gst_treatment === 'overseas';
    const interState =
        overseas || customer?.gst_treatment === 'sez' || (data.place_of_supply_id !== '' && Number(data.place_of_supply_id) !== settings.state_id);

    const totals = useMemo(
        () => calculateInvoice(linesForMath(data.lines, taxRates), interState, settings.charges_tax, settings.round_off),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [data.lines, interState],
    );

    const scheduleChanged =
        isEdit &&
        profile.occurrences > 0 &&
        (data.start_date !== profile.start_date || data.repeat_every !== String(profile.repeat_every) || data.repeat_unit !== profile.repeat_unit);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        errorLookup.current = lineErrorLookup(data.lines);
        transform((d) => ({ ...d, lines: linesForSubmit(d.lines) }));
        if (isEdit) put(route('recurring-invoices.update', profile.id), { preserveScroll: true });
        else post(route('recurring-invoices.store'), { preserveScroll: true });
    };

    const lineError = (i: number, field: string) => errorLookup.current?.(errors as Record<string, string>)(i, field);
    const unitLabel = (units[data.repeat_unit] ?? '').toLowerCase();

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Recurring invoices', href: route('recurring-invoices.index') },
                { title: pageTitle, href: '#' },
            ]}
        >
            <Head title={pageTitle} />

            <form onSubmit={submit} className="space-y-8 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{pageTitle}</h1>
                    <p className="text-muted-foreground text-sm">Each invoice gets the next number in your series, dated on its scheduled day.</p>
                </div>

                <FormSection title="Profile & schedule">
                    <div className="grid max-w-5xl gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <FormField label="Profile name" required error={errors.profile_name} hint="For you only, e.g. “Office rent – Acme”.">
                            <Input
                                id="profile_name"
                                value={data.profile_name}
                                onChange={(e) => setData('profile_name', e.target.value)}
                                maxLength={100}
                                autoFocus={!isEdit}
                            />
                        </FormField>
                        <FormField label="Customer" required error={errors.contact_id}>
                            <NativeSelect
                                id="contact_id"
                                value={data.contact_id}
                                onChange={(e) => {
                                    const c = customers.find((x) => String(x.id) === e.target.value);
                                    setData((prev) => ({ ...prev, contact_id: e.target.value, ...(c ? customerDefaults(c) : {}) }));
                                }}
                                required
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

                        <FormField label="Repeat every" required error={errors.repeat_every || errors.repeat_unit}>
                            <div className="flex gap-2">
                                <Input
                                    id="repeat_every"
                                    type="number"
                                    min={1}
                                    max={99}
                                    className="w-20"
                                    value={data.repeat_every}
                                    onChange={(e) => setData('repeat_every', e.target.value)}
                                />
                                <NativeSelect aria-label="Unit" value={data.repeat_unit} onChange={(e) => setData('repeat_unit', e.target.value)}>
                                    {Object.entries(units).map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                            {data.repeat_every !== '1' ? 's' : ''}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </div>
                        </FormField>
                        <FormField
                            label="First invoice on"
                            required
                            error={errors.start_date}
                            hint={data.repeat_unit === 'month' ? 'On the 29th–31st, shorter months use their last day.' : undefined}
                        >
                            <Input
                                id="start_date"
                                type="date"
                                value={data.start_date}
                                onChange={(e) => setData('start_date', e.target.value)}
                                required
                            />
                        </FormField>
                        <FormField label="Ends on" error={errors.end_date} hint="Leave empty to repeat until you stop it.">
                            <Input
                                id="end_date"
                                type="date"
                                min={data.start_date}
                                value={data.end_date}
                                onChange={(e) => setData('end_date', e.target.value)}
                            />
                        </FormField>

                        <FormField label="Payment terms" error={errors.payment_term_id} hint="Sets each invoice’s due date.">
                            <NativeSelect
                                id="payment_term_id"
                                value={data.payment_term_id}
                                onChange={(e) => setData('payment_term_id', e.target.value)}
                            >
                                <option value="">Due on the invoice date</option>
                                {paymentTerms.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField
                            label="When an invoice is made"
                            required
                            error={errors.after_create}
                            className="lg:col-span-2"
                            hint={
                                data.after_create === 'email' && customer && !customer.email
                                    ? 'This customer has no email address, so invoices are only marked as sent.'
                                    : undefined
                            }
                        >
                            <NativeSelect id="after_create" value={data.after_create} onChange={(e) => setData('after_create', e.target.value)}>
                                {Object.entries(afterCreate).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    </div>
                    <p className="text-muted-foreground flex items-center gap-2 text-sm">
                        <Info className="size-4 shrink-0" />
                        {data.start_date
                            ? `Invoices are made every ${data.repeat_every === '1' ? '' : `${data.repeat_every} `}${unitLabel}${data.repeat_every === '1' ? '' : 's'} from ${formatDate(data.start_date)}${data.end_date ? ` until ${formatDate(data.end_date)}` : ''}.`
                            : 'Choose the date of the first invoice.'}
                        {scheduleChanged && ' Changing the schedule restarts it from the new first date.'}
                    </p>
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
                        <FormField label="Customer notes" error={errors.customer_notes} hint="Printed on every invoice.">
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
                        {isEdit ? 'Save changes' : 'Create profile'}
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={isEdit ? route('recurring-invoices.show', profile.id) : route('recurring-invoices.index')}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
