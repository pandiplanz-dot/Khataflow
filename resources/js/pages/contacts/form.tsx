import { FormField, FormSection } from '@/components/form-field';
import { NativeSelect } from '@/components/native-select';
import { type PortalInfo, PortalCard } from '@/components/portal-card';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type ContactKind, type GstTreatment, type PaymentTerm, type SharedData, type State } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Info, LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

const ADDRESS_FIELDS = ['address_line1', 'address_line2', 'city', 'state_id', 'pincode', 'country'] as const;

type ContactRecord = Record<string, string | number | boolean | null> & { id: number; display_name: string };

type FormData = {
    contact_type: 'business' | 'individual';
    display_name: string;
    company_name: string;
    contact_person: string;
    email: string;
    phone: string;
    gst_treatment: string;
    gstin: string;
    pan: string;
    place_of_supply_id: string;
    billing_address_line1: string;
    billing_address_line2: string;
    billing_city: string;
    billing_state_id: string;
    billing_pincode: string;
    billing_country: string;
    shipping_address_line1: string;
    shipping_address_line2: string;
    shipping_city: string;
    shipping_state_id: string;
    shipping_pincode: string;
    shipping_country: string;
    shipping_same_as_billing: boolean;
    payment_term_id: string;
    opening_balance: string;
    notes: string;
};

interface Props {
    type: ContactKind;
    contact: ContactRecord | null;
    states: State[];
    paymentTerms: PaymentTerm[];
    defaultPaymentTermId: number | null;
    gstTreatments: Record<string, GstTreatment>;
    portal: PortalInfo | null;
}

const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

function defaults(contact: ContactRecord | null, defaultPaymentTermId: number | null): FormData {
    const sameAddress = contact ? ADDRESS_FIELDS.every((f) => str(contact[`billing_${f}`]) === str(contact[`shipping_${f}`])) : true;
    const opening = contact ? Number(contact.opening_balance) : 0;

    return {
        contact_type: (contact?.contact_type as FormData['contact_type']) ?? 'business',
        display_name: str(contact?.display_name),
        company_name: str(contact?.company_name),
        contact_person: str(contact?.contact_person),
        email: str(contact?.email),
        phone: str(contact?.phone),
        gst_treatment: str(contact?.gst_treatment) || 'registered',
        gstin: str(contact?.gstin),
        pan: str(contact?.pan),
        place_of_supply_id: str(contact?.place_of_supply_id),
        billing_address_line1: str(contact?.billing_address_line1),
        billing_address_line2: str(contact?.billing_address_line2),
        billing_city: str(contact?.billing_city),
        billing_state_id: str(contact?.billing_state_id),
        billing_pincode: str(contact?.billing_pincode),
        billing_country: str(contact?.billing_country) || 'India',
        shipping_address_line1: str(contact?.shipping_address_line1),
        shipping_address_line2: str(contact?.shipping_address_line2),
        shipping_city: str(contact?.shipping_city),
        shipping_state_id: str(contact?.shipping_state_id),
        shipping_pincode: str(contact?.shipping_pincode),
        shipping_country: str(contact?.shipping_country) || 'India',
        shipping_same_as_billing: sameAddress,
        payment_term_id: contact ? str(contact.payment_term_id) : str(defaultPaymentTermId),
        opening_balance: opening ? opening.toFixed(2) : '',
        notes: str(contact?.notes),
    };
}

export default function ContactForm({ type, contact, states, paymentTerms, defaultPaymentTermId, gstTreatments, portal }: Props) {
    const { auth } = usePage<SharedData>().props;
    const isEdit = contact !== null;
    const plural = `${type}s`;
    const listTitle = type === 'customer' ? 'Customers' : 'Vendors';
    const pageTitle = isEdit ? `Edit ${contact.display_name}` : `New ${type}`;

    const { data, setData, post, put, errors, processing } = useForm<FormData>(defaults(contact, defaultPaymentTermId));

    const treatment = gstTreatments[data.gst_treatment];
    const placeOfSupply = states.find((s) => String(s.id) === data.place_of_supply_id);
    const companyState = states.find((s) => s.id === auth.company?.state_id);

    // Same rule invoices will use: overseas or a different state means IGST, same state means CGST + SGST.
    const taxHint = !treatment?.place_of_supply
        ? 'Exports: IGST (or zero-rated under LUT) applies.'
        : placeOfSupply && companyState
          ? placeOfSupply.id === companyState.id
              ? `Same state as your company (${companyState.name}): CGST + SGST will apply.`
              : `Different state from your company (${companyState.name}): IGST will apply.`
          : null;

    // GSTIN = 2-digit state code + PAN + 3 more characters. Fill place of supply and PAN from it.
    const onGstinChange = (value: string) => {
        const gstin = value.toUpperCase().replace(/\s/g, '').slice(0, 15);
        setData((prev) => {
            const next = { ...prev, gstin };
            const state = gstin.length >= 2 ? states.find((s) => s.gst_code === gstin.slice(0, 2)) : undefined;
            if (state && prev.gst_treatment !== 'sez') next.place_of_supply_id = String(state.id);
            if (state && !prev.billing_state_id) next.billing_state_id = String(state.id);
            if (gstin.length >= 12) next.pan = gstin.slice(2, 12);
            return next;
        });
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (isEdit) put(route(`${plural}.update`, contact.id));
        else post(route(`${plural}.store`));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: listTitle, href: route(`${plural}.index`) },
                { title: pageTitle, href: '#' },
            ]}
        >
            <Head title={pageTitle} />

            {isEdit && portal && (
                <div className="px-4 pt-6">
                    <PortalCard contactId={contact.id} portal={portal} />
                </div>
            )}

            <form onSubmit={submit} className="max-w-4xl space-y-8 px-4 py-6">
                <div>
                    <h2 className="text-xl font-semibold tracking-tight">{pageTitle}</h2>
                    <p className="text-muted-foreground text-sm">Fields marked * are required.</p>
                </div>

                <FormSection title="Basic details">
                    <div className="flex gap-2" role="radiogroup" aria-label="Contact type">
                        {(['business', 'individual'] as const).map((t) => (
                            <button
                                key={t}
                                type="button"
                                role="radio"
                                aria-checked={data.contact_type === t}
                                onClick={() => setData('contact_type', t)}
                                className={cn(
                                    'rounded-md border px-4 py-2 text-sm capitalize',
                                    data.contact_type === t ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted',
                                )}
                            >
                                {t}
                            </button>
                        ))}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Display name" required error={errors.display_name} hint="Shown on invoices and in lists">
                            <Input id="display_name" value={data.display_name} onChange={(e) => setData('display_name', e.target.value)} required />
                        </FormField>
                        {data.contact_type === 'business' && (
                            <FormField label="Company name" error={errors.company_name}>
                                <Input id="company_name" value={data.company_name} onChange={(e) => setData('company_name', e.target.value)} />
                            </FormField>
                        )}
                        <FormField label="Contact person" error={errors.contact_person}>
                            <Input id="contact_person" value={data.contact_person} onChange={(e) => setData('contact_person', e.target.value)} />
                        </FormField>
                        <FormField label="Email" error={errors.email}>
                            <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                        </FormField>
                        <FormField label="Phone" error={errors.phone}>
                            <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                        </FormField>
                    </div>
                </FormSection>

                <FormSection title="GST details">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="GST treatment" required error={errors.gst_treatment}>
                            <NativeSelect id="gst_treatment" value={data.gst_treatment} onChange={(e) => setData('gst_treatment', e.target.value)}>
                                {Object.entries(gstTreatments).map(([key, t]) => (
                                    <option key={key} value={key}>
                                        {t.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        {treatment?.gstin && (
                            <FormField label="GSTIN" required error={errors.gstin} hint="Fills in place of supply and PAN">
                                <Input
                                    id="gstin"
                                    value={data.gstin}
                                    onChange={(e) => onGstinChange(e.target.value)}
                                    placeholder="29ABCDE1234F1Z5"
                                    className="font-mono uppercase"
                                />
                            </FormField>
                        )}
                        {treatment?.place_of_supply && (
                            <FormField label="Place of supply" required error={errors.place_of_supply_id}>
                                <NativeSelect
                                    id="place_of_supply_id"
                                    value={data.place_of_supply_id}
                                    onChange={(e) => setData('place_of_supply_id', e.target.value)}
                                >
                                    <option value="">Select state</option>
                                    {states.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name} ({s.gst_code})
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                        )}
                        <FormField label="PAN" error={errors.pan}>
                            <Input
                                id="pan"
                                value={data.pan}
                                onChange={(e) => setData('pan', e.target.value.toUpperCase().slice(0, 10))}
                                placeholder="ABCDE1234F"
                                className="font-mono uppercase"
                            />
                        </FormField>
                    </div>
                    {taxHint && (
                        <p className="bg-muted flex items-center gap-2 rounded-md px-3 py-2 text-sm">
                            <Info className="text-muted-foreground size-4 shrink-0" /> {taxHint}
                        </p>
                    )}
                </FormSection>

                <FormSection title="Address">
                    <div className="grid gap-8 lg:grid-cols-2">
                        <AddressFields prefix="billing" title="Billing address" data={data} setData={setData} errors={errors} states={states} />
                        <div className="space-y-3">
                            <label className="flex cursor-pointer items-center gap-2 text-sm">
                                <Checkbox
                                    checked={data.shipping_same_as_billing}
                                    onCheckedChange={(v) => setData('shipping_same_as_billing', v === true)}
                                />
                                Shipping address same as billing
                            </label>
                            {!data.shipping_same_as_billing && (
                                <AddressFields
                                    prefix="shipping"
                                    title="Shipping address"
                                    data={data}
                                    setData={setData}
                                    errors={errors}
                                    states={states}
                                />
                            )}
                        </div>
                    </div>
                </FormSection>

                <FormSection title="Other details">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Payment terms" error={errors.payment_term_id} hint="Sets the due date on new invoices">
                            <NativeSelect
                                id="payment_term_id"
                                value={data.payment_term_id}
                                onChange={(e) => setData('payment_term_id', e.target.value)}
                            >
                                <option value="">None</option>
                                {paymentTerms.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        <FormField
                            label="Opening balance (₹)"
                            error={errors.opening_balance}
                            hint={type === 'customer' ? 'Amount they owed you before using KhataFlow' : 'Amount you owed them before using KhataFlow'}
                        >
                            <Input
                                id="opening_balance"
                                inputMode="decimal"
                                value={data.opening_balance}
                                onChange={(e) => setData('opening_balance', e.target.value.replace(/[^0-9.]/g, ''))}
                                placeholder="0.00"
                            />
                        </FormField>
                        <FormField label="Notes" error={errors.notes} className="sm:col-span-2">
                            <textarea
                                id="notes"
                                rows={3}
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                className="border-input bg-background focus-visible:ring-ring rounded-md border px-3 py-2 text-sm focus-visible:ring-2 focus-visible:outline-hidden"
                            />
                        </FormField>
                    </div>
                </FormSection>

                <div className="flex items-center gap-3 border-t pt-6">
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {isEdit ? 'Save changes' : `Create ${type}`}
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={route(`${plural}.index`)}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}

function AddressFields({
    prefix,
    title,
    data,
    setData,
    errors,
    states,
}: {
    prefix: 'billing' | 'shipping';
    title: string;
    data: FormData;
    setData: <K extends keyof FormData>(key: K, value: FormData[K]) => void;
    errors: Partial<Record<keyof FormData, string>>;
    states: State[];
}) {
    const key = <F extends (typeof ADDRESS_FIELDS)[number]>(f: F) => `${prefix}_${f}` as `${typeof prefix}_${F}`;
    const india = data[key('country')] === 'India';

    return (
        <div className="space-y-3">
            <p className="text-sm font-medium">{title}</p>
            <FormField label="Address line 1" error={errors[key('address_line1')]}>
                <Input id={key('address_line1')} value={data[key('address_line1')]} onChange={(e) => setData(key('address_line1'), e.target.value)} />
            </FormField>
            <FormField label="Address line 2" error={errors[key('address_line2')]}>
                <Input id={key('address_line2')} value={data[key('address_line2')]} onChange={(e) => setData(key('address_line2'), e.target.value)} />
            </FormField>
            <div className="grid gap-3 sm:grid-cols-2">
                <FormField label="City" error={errors[key('city')]}>
                    <Input id={key('city')} value={data[key('city')]} onChange={(e) => setData(key('city'), e.target.value)} />
                </FormField>
                <FormField label={india ? 'Pincode' : 'Postal code'} error={errors[key('pincode')]}>
                    <Input
                        id={key('pincode')}
                        inputMode={india ? 'numeric' : 'text'}
                        value={data[key('pincode')]}
                        onChange={(e) => setData(key('pincode'), india ? e.target.value.replace(/\D/g, '').slice(0, 6) : e.target.value)}
                    />
                </FormField>
                {india && (
                    <FormField label="State" error={errors[key('state_id')]}>
                        <NativeSelect id={key('state_id')} value={data[key('state_id')]} onChange={(e) => setData(key('state_id'), e.target.value)}>
                            <option value="">Select state</option>
                            {states.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                )}
                <FormField label="Country" error={errors[key('country')]}>
                    <Input
                        id={key('country')}
                        value={data[key('country')]}
                        onChange={(e) => {
                            setData(key('country'), e.target.value);
                            if (e.target.value !== 'India') setData(key('state_id'), '');
                        }}
                    />
                </FormField>
            </div>
        </div>
    );
}
