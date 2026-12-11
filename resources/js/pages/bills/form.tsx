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
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { addDays, calculateInvoice, today } from '@/lib/invoice-math';
import { type PaymentTerm, type State } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { Info, LoaderCircle, Paperclip } from 'lucide-react';
import { FormEventHandler, useMemo, useRef } from 'react';

interface Vendor {
    id: number;
    display_name: string;
    company_name: string | null;
    gstin: string | null;
    gst_treatment: string;
    place_of_supply_id: number | null;
    payment_term_id: number | null;
}

interface SavedBill {
    id: number;
    contact_id: number;
    bill_number: string;
    reference: string | null;
    bill_date: string;
    due_date: string;
    payment_term_id: number | null;
    source_of_supply_id: number | null;
    notes: string | null;
    attachment_name: string | null;
    has_attachment: boolean;
    items: SavedLine[];
}

interface Props {
    bill: SavedBill | null;
    vendors: Vendor[];
    items: CatalogItem[];
    taxRates: TaxRateOption[];
    defaultTaxRateId: number | null;
    paymentTerms: PaymentTerm[];
    states: State[];
    taxPreferences: Record<string, string>;
    taxChargingTreatments: string[];
    settings: { state_id: number; round_off: boolean };
    preselectedVendorId?: number | null;
}

type FormData = {
    contact_id: string;
    bill_number: string;
    reference: string;
    bill_date: string;
    due_date: string;
    payment_term_id: string;
    source_of_supply_id: string;
    notes: string;
    attachment: File | null;
    remove_attachment: boolean;
    lines: EditorLine[];
};

const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

export default function BillForm(props: Props) {
    const { bill, vendors, items, taxRates, defaultTaxRateId, paymentTerms, states, taxPreferences, taxChargingTreatments, settings } = props;
    const can = useCan();
    const isEdit = bill !== null;
    const pageTitle = isEdit ? `Edit bill ${bill.bill_number}` : 'Record bill';

    function vendorDefaults(v: Vendor, billDate: string) {
        const term = paymentTerms.find((t) => t.id === v.payment_term_id);
        return {
            contact_id: String(v.id),
            source_of_supply_id: v.gst_treatment === 'overseas' ? '' : str(v.place_of_supply_id),
            payment_term_id: str(v.payment_term_id),
            due_date: term ? addDays(billDate, term.days) : billDate,
        };
    }

    const initial = (): FormData => {
        if (bill) {
            return {
                contact_id: String(bill.contact_id),
                bill_number: bill.bill_number,
                reference: str(bill.reference),
                bill_date: bill.bill_date,
                due_date: bill.due_date,
                payment_term_id: str(bill.payment_term_id),
                source_of_supply_id: str(bill.source_of_supply_id),
                notes: str(bill.notes),
                attachment: null,
                remove_attachment: false,
                lines: bill.items.map((l) => lineFromSaved(l, taxRates)),
            };
        }
        const date = today();
        const base: FormData = {
            contact_id: '',
            bill_number: '',
            reference: '',
            bill_date: date,
            due_date: date,
            payment_term_id: '',
            source_of_supply_id: '',
            notes: '',
            attachment: null,
            remove_attachment: false,
            lines: [newLine(defaultTaxRateId)],
        };
        const pre = vendors.find((v) => v.id === props.preselectedVendorId);
        return pre ? { ...base, ...vendorDefaults(pre, date) } : base;
    };

    const { data, setData, transform, post, errors, processing, progress } = useForm<FormData>(initial());
    const errorLookup = useRef<ReturnType<typeof lineErrorLookup> | null>(null);

    const vendor = vendors.find((v) => String(v.id) === data.contact_id);
    const overseas = vendor?.gst_treatment === 'overseas';
    const chargesTax = vendor ? taxChargingTreatments.includes(vendor.gst_treatment) : true;
    const interState = overseas || (data.source_of_supply_id !== '' && Number(data.source_of_supply_id) !== settings.state_id);
    const companyState = states.find((s) => s.id === settings.state_id);

    const totals = useMemo(
        () => calculateInvoice(linesForMath(data.lines, taxRates), interState, chargesTax, settings.round_off),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [data.lines, interState, chargesTax],
    );

    const onVendorChange = (id: string) => {
        const v = vendors.find((x) => String(x.id) === id);
        setData((prev) => ({ ...prev, contact_id: id, ...(v ? vendorDefaults(v, prev.bill_date) : {}) }));
    };

    const onTermChange = (id: string) => {
        const term = paymentTerms.find((t) => String(t.id) === id);
        setData((prev) => ({ ...prev, payment_term_id: id, due_date: term ? addDays(prev.bill_date, term.days) : prev.due_date }));
    };

    const onDateChange = (date: string) => {
        const term = paymentTerms.find((t) => String(t.id) === data.payment_term_id);
        setData((prev) => ({ ...prev, bill_date: date, due_date: term && date ? addDays(date, term.days) : prev.due_date }));
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        errorLookup.current = lineErrorLookup(data.lines);

        // Files cannot travel in a PUT, so an update is a POST that Laravel reads as PUT.
        transform((d) => ({ ...d, ...(isEdit ? { _method: 'put' } : {}), lines: linesForSubmit(d.lines) }));

        if (isEdit) post(route('bills.update', bill.id), { preserveScroll: true });
        else post(route('bills.store'), { preserveScroll: true });
    };

    const lineError = (i: number, field: string) => errorLookup.current?.(errors as Record<string, string>)(i, field);

    const taxHint = !vendor
        ? null
        : !chargesTax
          ? overseas
              ? 'Import from abroad: no GST on the vendor’s invoice (IGST is paid at customs).'
              : 'This vendor is not a regular GST-registered business, so their bill carries no GST.'
          : vendor.gst_treatment === 'sez'
            ? 'SEZ vendor: GST on their bill is IGST.'
            : data.source_of_supply_id
              ? interState
                  ? `Supplied from outside ${companyState?.name ?? 'your state'}: the vendor charges IGST.`
                  : `Supplied within ${companyState?.name ?? 'your state'}: the vendor charges CGST + SGST.`
              : null;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Bills', href: route('bills.index') },
                { title: pageTitle, href: '#' },
            ]}
        >
            <Head title={pageTitle} />

            <form onSubmit={submit} className="space-y-8 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{pageTitle}</h1>
                    <p className="text-muted-foreground text-sm">Copy the details from your vendor’s invoice. GST is checked against their state.</p>
                </div>

                <FormSection title="Vendor & dates">
                    <div className="grid max-w-5xl gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <FormField
                            label="Vendor"
                            required
                            error={errors.contact_id}
                            className="sm:col-span-2 lg:col-span-1"
                            hint={
                                can('vendors.create') ? (
                                    <Link href={route('vendors.create')} className="underline">
                                        Add a new vendor
                                    </Link>
                                ) : undefined
                            }
                        >
                            <NativeSelect
                                id="contact_id"
                                value={data.contact_id}
                                onChange={(e) => onVendorChange(e.target.value)}
                                required
                                autoFocus={!isEdit}
                            >
                                <option value="">Choose a vendor</option>
                                {vendors.map((v) => (
                                    <option key={v.id} value={v.id}>
                                        {v.display_name}
                                        {v.gstin ? ` · ${v.gstin}` : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField label="Bill number" required error={errors.bill_number} hint="The number printed on the vendor’s invoice.">
                            <Input
                                id="bill_number"
                                value={data.bill_number}
                                onChange={(e) => setData('bill_number', e.target.value)}
                                maxLength={40}
                                required
                            />
                        </FormField>
                        <FormField label="Reference" error={errors.reference} hint="Your PO or GRN number, if any.">
                            <Input id="reference" value={data.reference} onChange={(e) => setData('reference', e.target.value)} maxLength={60} />
                        </FormField>
                        <FormField label="Source of supply" required={!overseas} error={errors.source_of_supply_id}>
                            <NativeSelect
                                id="source_of_supply_id"
                                value={data.source_of_supply_id}
                                onChange={(e) => setData('source_of_supply_id', e.target.value)}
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
                        <FormField label="Bill date" required error={errors.bill_date}>
                            <Input
                                id="bill_date"
                                type="date"
                                value={data.bill_date}
                                max={today()}
                                onChange={(e) => onDateChange(e.target.value)}
                                required
                            />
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
                                min={data.bill_date}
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
                        chargesTax={chargesTax}
                        interState={interState}
                        totals={totals}
                        lineError={lineError}
                        error={errors['lines' as keyof typeof errors]}
                    />
                </FormSection>

                <div className="grid gap-8 lg:grid-cols-[1fr_360px]">
                    <div className="grid content-start gap-4">
                        <FormField label="Notes" error={errors.notes} hint="For your team. Not shared with the vendor.">
                            <Textarea id="notes" value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={3} />
                        </FormField>
                        <FormField label="Attach the vendor’s invoice" error={errors.attachment} hint="PDF, JPG, PNG or WebP, up to 5 MB.">
                            <Input
                                id="attachment"
                                type="file"
                                accept=".pdf,.jpg,.jpeg,.png,.webp"
                                onChange={(e) => setData((prev) => ({ ...prev, attachment: e.target.files?.[0] ?? null, remove_attachment: false }))}
                            />
                            {progress && <progress value={progress.percentage} max="100" className="w-full" />}
                            {isEdit && bill.has_attachment && !data.attachment && (
                                <div className="flex flex-wrap items-center gap-3 text-sm">
                                    <a
                                        href={route('bills.attachment', bill.id)}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex items-center gap-1 underline"
                                    >
                                        <Paperclip className="size-4" /> {bill.attachment_name}
                                    </a>
                                    <div className="flex items-center gap-2">
                                        <Checkbox
                                            id="remove_attachment"
                                            checked={data.remove_attachment}
                                            onCheckedChange={(v) => setData('remove_attachment', v === true)}
                                        />
                                        <Label htmlFor="remove_attachment" className="font-normal">
                                            Remove it
                                        </Label>
                                    </div>
                                </div>
                            )}
                        </FormField>
                    </div>

                    <TotalsBox totals={totals} chargesTax={chargesTax} interState={interState} roundOff={settings.round_off} />
                </div>

                <div className="flex items-center gap-3 border-t pt-6">
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {isEdit ? 'Save changes' : 'Save bill'}
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={isEdit ? route('bills.show', bill.id) : route('bills.index')}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
