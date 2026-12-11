import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type Company, type State } from '@/types';
import { ImageUp, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';

export type CompanyFormData = {
    name: string;
    legal_name: string;
    gstin: string;
    pan: string;
    email: string;
    phone: string;
    website: string;
    address_line1: string;
    address_line2: string;
    city: string;
    state_id: string;
    pincode: string;
    currency: string;
    fy_start_month: string;
    logo: File | null;
    remove_logo: boolean;
};

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

export function companyFormDefaults(company?: Company | null): CompanyFormData {
    return {
        name: company?.name ?? '',
        legal_name: company?.legal_name ?? '',
        gstin: company?.gstin ?? '',
        pan: company?.pan ?? '',
        email: company?.email ?? '',
        phone: company?.phone ?? '',
        website: company?.website ?? '',
        address_line1: company?.address_line1 ?? '',
        address_line2: company?.address_line2 ?? '',
        city: company?.city ?? '',
        state_id: company?.state_id ? String(company.state_id) : '',
        pincode: company?.pincode ?? '',
        currency: company?.currency ?? 'INR',
        fy_start_month: String(company?.fy_start_month ?? 4),
        logo: null,
        remove_logo: false,
    };
}

interface Props {
    data: CompanyFormData;
    setData: <K extends keyof CompanyFormData>(key: K, value: CompanyFormData[K]) => void;
    errors: Partial<Record<keyof CompanyFormData, string>>;
    states: State[];
    currencies: Record<string, string>;
    currentLogoUrl?: string | null;
}

/** Company details form shared by first-time setup and the Company settings page. */
export function CompanyForm({ data, setData, errors, states, currencies, currentLogoUrl }: Props) {
    const [preview, setPreview] = useState<string | null>(null);

    useEffect(() => {
        if (!data.logo) {
            setPreview(null);
            return;
        }
        const url = URL.createObjectURL(data.logo);
        setPreview(url);
        return () => URL.revokeObjectURL(url);
    }, [data.logo]);

    const shownLogo = preview ?? (data.remove_logo ? null : currentLogoUrl);

    // A GSTIN holds the state code (characters 1-2) and the PAN (characters 3-12): fill them in for the user.
    const onGstinChange = (value: string) => {
        const gstin = value.toUpperCase().replace(/\s/g, '').slice(0, 15);
        setData('gstin', gstin);

        if (gstin.length >= 2) {
            const state = states.find((s) => s.gst_code === gstin.slice(0, 2));
            if (state) setData('state_id', String(state.id));
        }
        if (gstin.length >= 12) {
            setData('pan', gstin.slice(2, 12));
        }
    };

    return (
        <div className="space-y-8">
            <section className="space-y-4">
                <h3 className="text-sm font-semibold tracking-wide text-muted-foreground uppercase">Business</h3>

                <div className="flex items-center gap-4">
                    <div className="flex size-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border bg-muted">
                        {shownLogo ? (
                            <img src={shownLogo} alt="Company logo" className="size-full object-contain" />
                        ) : (
                            <ImageUp className="size-6 text-muted-foreground" />
                        )}
                    </div>
                    <div className="space-y-1.5">
                        <Label htmlFor="logo" className="cursor-pointer text-sm font-medium underline-offset-4 hover:underline">
                            {shownLogo ? 'Change logo' : 'Upload logo'}
                        </Label>
                        <input
                            id="logo"
                            type="file"
                            accept="image/png,image/jpeg,image/webp"
                            className="sr-only"
                            onChange={(e) => {
                                setData('logo', e.target.files?.[0] ?? null);
                                setData('remove_logo', false);
                            }}
                        />
                        <p className="text-xs text-muted-foreground">PNG, JPG or WebP, up to 1 MB. Shown on invoices.</p>
                        {shownLogo && (
                            <button
                                type="button"
                                className="flex items-center gap-1 text-xs text-red-600 hover:underline"
                                onClick={() => {
                                    setData('logo', null);
                                    setData('remove_logo', Boolean(currentLogoUrl));
                                }}
                            >
                                <Trash2 className="size-3" /> Remove
                            </button>
                        )}
                        <InputError message={errors.logo} />
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Business name" error={errors.name} required>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="e.g. Sri Murugan Traders" required />
                    </Field>
                    <Field label="Legal name" error={errors.legal_name} hint="As registered, if different">
                        <Input id="legal_name" value={data.legal_name} onChange={(e) => setData('legal_name', e.target.value)} />
                    </Field>
                    <Field label="GSTIN" error={errors.gstin} hint="Fills in state and PAN for you">
                        <Input
                            id="gstin"
                            value={data.gstin}
                            onChange={(e) => onGstinChange(e.target.value)}
                            placeholder="33ABCDE1234F1Z5"
                            className="font-mono uppercase"
                        />
                    </Field>
                    <Field label="PAN" error={errors.pan}>
                        <Input
                            id="pan"
                            value={data.pan}
                            onChange={(e) => setData('pan', e.target.value.toUpperCase().slice(0, 10))}
                            placeholder="ABCDE1234F"
                            className="font-mono uppercase"
                        />
                    </Field>
                </div>
            </section>

            <section className="space-y-4">
                <h3 className="text-sm font-semibold tracking-wide text-muted-foreground uppercase">Contact</h3>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Email" error={errors.email}>
                        <Input id="email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} placeholder="accounts@business.in" />
                    </Field>
                    <Field label="Phone" error={errors.phone}>
                        <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} placeholder="98765 43210" />
                    </Field>
                    <Field label="Website" error={errors.website} className="sm:col-span-2">
                        <Input id="website" value={data.website} onChange={(e) => setData('website', e.target.value)} placeholder="https://" />
                    </Field>
                </div>
            </section>

            <section className="space-y-4">
                <h3 className="text-sm font-semibold tracking-wide text-muted-foreground uppercase">Address</h3>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Address line 1" error={errors.address_line1} required className="sm:col-span-2">
                        <Input id="address_line1" value={data.address_line1} onChange={(e) => setData('address_line1', e.target.value)} required />
                    </Field>
                    <Field label="Address line 2" error={errors.address_line2} className="sm:col-span-2">
                        <Input id="address_line2" value={data.address_line2} onChange={(e) => setData('address_line2', e.target.value)} />
                    </Field>
                    <Field label="City" error={errors.city} required>
                        <Input id="city" value={data.city} onChange={(e) => setData('city', e.target.value)} required />
                    </Field>
                    <Field label="Pincode" error={errors.pincode} required>
                        <Input
                            id="pincode"
                            inputMode="numeric"
                            value={data.pincode}
                            onChange={(e) => setData('pincode', e.target.value.replace(/\D/g, '').slice(0, 6))}
                            required
                        />
                    </Field>
                    <Field label="State" error={errors.state_id} required hint="Decides CGST + SGST or IGST on invoices" className="sm:col-span-2">
                        <NativeSelect id="state_id" value={data.state_id} onChange={(e) => setData('state_id', e.target.value)} required>
                            <option value="">Select state</option>
                            {states.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name} ({s.gst_code})
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>
            </section>

            <section className="space-y-4">
                <h3 className="text-sm font-semibold tracking-wide text-muted-foreground uppercase">Accounting</h3>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Financial year starts in" error={errors.fy_start_month} required>
                        <NativeSelect id="fy_start_month" value={data.fy_start_month} onChange={(e) => setData('fy_start_month', e.target.value)}>
                            {MONTHS.map((m, i) => (
                                <option key={m} value={i + 1}>
                                    {m}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                    <Field label="Currency" error={errors.currency} required>
                        <NativeSelect id="currency" value={data.currency} onChange={(e) => setData('currency', e.target.value)}>
                            {Object.entries(currencies).map(([code, label]) => (
                                <option key={code} value={code}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                    </Field>
                </div>
            </section>
        </div>
    );
}

function Field({
    label,
    error,
    hint,
    required,
    className,
    children,
}: {
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
    className?: string;
    children: React.ReactNode;
}) {
    const id = (children as React.ReactElement<{ id?: string }>).props.id;

    return (
        <div className={`grid content-start gap-1.5 ${className ?? ''}`}>
            <Label htmlFor={id}>
                {label}
                {required && <span className="text-red-500"> *</span>}
            </Label>
            {children}
            {error ? <InputError message={error} /> : hint && <p className="text-xs text-muted-foreground">{hint}</p>}
        </div>
    );
}
