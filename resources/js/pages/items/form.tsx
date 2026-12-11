import { FormField, FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { cleanAmount, formatMoney, formatPercent } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

type ItemType = 'goods' | 'service';

type ItemRecord = Record<string, string | number | boolean | null> & { id: number; name: string };

interface Props {
    item: ItemRecord | null;
    units: { id: number; name: string; uqc: string }[];
    taxRates: { id: number; name: string; rate: string }[];
    defaultTaxRateId: number | null;
    taxPreferences: Record<string, string>;
    itemTypes: Record<ItemType, string>;
}

type FormData = {
    type: ItemType;
    name: string;
    sku: string;
    unit_id: string;
    hsn_sac: string;
    tax_preference: string;
    tax_rate_id: string;
    is_sellable: boolean;
    selling_price: string;
    sales_description: string;
    is_purchasable: boolean;
    purchase_price: string;
    purchase_description: string;
};

const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

function defaults(item: ItemRecord | null, defaultTaxRateId: number | null): FormData {
    return {
        type: (item?.type as ItemType) ?? 'goods',
        name: str(item?.name),
        sku: str(item?.sku),
        unit_id: str(item?.unit_id),
        hsn_sac: str(item?.hsn_sac),
        tax_preference: str(item?.tax_preference) || 'taxable',
        tax_rate_id: item ? str(item.tax_rate_id) : str(defaultTaxRateId),
        is_sellable: item ? Boolean(item.is_sellable) : true,
        selling_price: str(item?.selling_price),
        sales_description: str(item?.sales_description),
        is_purchasable: item ? Boolean(item.is_purchasable) : false,
        purchase_price: str(item?.purchase_price),
        purchase_description: str(item?.purchase_description),
    };
}

export default function ItemForm({ item, units, taxRates, defaultTaxRateId, taxPreferences, itemTypes }: Props) {
    const can = useCan();
    const isEdit = item !== null;
    const pageTitle = isEdit ? `Edit ${item.name}` : 'New item';
    const { data, setData, post, put, errors, processing } = useForm<FormData>(defaults(item, defaultTaxRateId));

    const isService = data.type === 'service';
    const taxable = data.tax_preference === 'taxable';
    const rate = taxRates.find((r) => String(r.id) === data.tax_rate_id);

    // Preview of the tax on one unit at the selling price, both ways it can be charged.
    const price = Number(data.selling_price);
    const taxPreview =
        taxable && rate && data.is_sellable && price > 0
            ? (() => {
                  const tax = (price * Number(rate.rate)) / 100;
                  return `On ${formatMoney(price)}: IGST ${formatMoney(tax)} (other states) or CGST ${formatMoney(tax / 2)} + SGST ${formatMoney(tax / 2)} (your state). Total ${formatMoney(price + tax)}.`;
              })()
            : null;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (isEdit) put(route('items.update', item.id));
        else post(route('items.store'));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Items', href: route('items.index') },
                { title: pageTitle, href: '#' },
            ]}
        >
            <Head title={pageTitle} />

            <form onSubmit={submit} className="max-w-4xl space-y-8 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">{pageTitle}</h1>
                    <p className="text-muted-foreground text-sm">Fields marked * are required.</p>
                </div>

                <FormSection title="Basic details">
                    <div className="inline-flex rounded-lg border p-1" role="radiogroup" aria-label="Item type">
                        {(Object.entries(itemTypes) as [ItemType, string][]).map(([value, label]) => (
                            <button
                                key={value}
                                type="button"
                                role="radio"
                                aria-checked={data.type === value}
                                onClick={() => setData('type', value)}
                                className={cn(
                                    'rounded-md px-4 py-1.5 text-sm font-medium transition-colors',
                                    data.type === value ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Name" required error={errors.name} className="sm:col-span-2">
                            <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} maxLength={150} autoFocus required />
                        </FormField>
                        <FormField label="SKU" error={errors.sku} hint="Your own product code, if you use one.">
                            <Input id="sku" value={data.sku} onChange={(e) => setData('sku', e.target.value)} maxLength={50} />
                        </FormField>
                        <FormField
                            label="Unit"
                            error={errors.unit_id}
                            hint={
                                can('company.manage') ? (
                                    <Link href={route('units.index')} className="underline">
                                        Manage units
                                    </Link>
                                ) : undefined
                            }
                        >
                            <NativeSelect id="unit_id" value={data.unit_id} onChange={(e) => setData('unit_id', e.target.value)}>
                                <option value="">No unit</option>
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name} ({u.uqc})
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    </div>
                </FormSection>

                <FormSection title="GST details">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField
                            label={isService ? 'SAC code' : 'HSN code'}
                            error={errors.hsn_sac}
                            hint={isService ? '6 digits starting with 99, e.g. 998314 (IT services).' : '4, 6 or 8 digits, e.g. 8471 (computers).'}
                        >
                            <Input
                                id="hsn_sac"
                                inputMode="numeric"
                                value={data.hsn_sac}
                                onChange={(e) => setData('hsn_sac', e.target.value.replace(/\D/g, '').slice(0, isService ? 6 : 8))}
                                className="font-mono"
                            />
                        </FormField>
                        <FormField label="Tax preference" required error={errors.tax_preference}>
                            <NativeSelect id="tax_preference" value={data.tax_preference} onChange={(e) => setData('tax_preference', e.target.value)}>
                                {Object.entries(taxPreferences).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                        {taxable && (
                            <FormField
                                label="GST rate"
                                required
                                error={errors.tax_rate_id}
                                hint={
                                    can('company.manage') ? (
                                        <Link href={route('tax-rates.index')} className="underline">
                                            Manage tax rates
                                        </Link>
                                    ) : undefined
                                }
                            >
                                <NativeSelect id="tax_rate_id" value={data.tax_rate_id} onChange={(e) => setData('tax_rate_id', e.target.value)}>
                                    <option value="">Choose a rate</option>
                                    {taxRates.map((r) => (
                                        <option key={r.id} value={r.id}>
                                            {r.name} ({formatPercent(r.rate)})
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                        )}
                    </div>
                    {!taxable && (
                        <p className="text-muted-foreground text-xs">
                            No GST will be charged on this item. It is reported separately in your GST returns.
                        </p>
                    )}
                </FormSection>

                <div className="grid gap-8 md:grid-cols-2">
                    <PriceSection
                        title="Sales information"
                        toggleLabel="Sell this item"
                        enabled={data.is_sellable}
                        onToggle={(v) => setData('is_sellable', v)}
                        priceId="selling_price"
                        priceLabel="Selling price (₹)"
                        price={data.selling_price}
                        onPrice={(v) => setData('selling_price', v)}
                        priceError={errors.selling_price}
                        descriptionId="sales_description"
                        description={data.sales_description}
                        onDescription={(v) => setData('sales_description', v)}
                        descriptionError={errors.sales_description}
                        descriptionHint="Shown on invoices."
                        footer={taxPreview}
                    />
                    <PriceSection
                        title="Purchase information"
                        toggleLabel="Buy this item"
                        enabled={data.is_purchasable}
                        onToggle={(v) => setData('is_purchasable', v)}
                        priceId="purchase_price"
                        priceLabel="Cost price (₹)"
                        price={data.purchase_price}
                        onPrice={(v) => setData('purchase_price', v)}
                        priceError={errors.purchase_price}
                        descriptionId="purchase_description"
                        description={data.purchase_description}
                        onDescription={(v) => setData('purchase_description', v)}
                        descriptionError={errors.purchase_description}
                        descriptionHint="Shown on bills from vendors."
                    />
                </div>
                <InputError message={errors.is_sellable} />

                <div className="flex items-center gap-3 border-t pt-6">
                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        {isEdit ? 'Save changes' : 'Create item'}
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={route('items.index')}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}

function PriceSection(props: {
    title: string;
    toggleLabel: string;
    enabled: boolean;
    onToggle: (v: boolean) => void;
    priceId: string;
    priceLabel: string;
    price: string;
    onPrice: (v: string) => void;
    priceError?: string;
    descriptionId: string;
    description: string;
    onDescription: (v: string) => void;
    descriptionError?: string;
    descriptionHint: string;
    footer?: string | null;
}) {
    return (
        <FormSection title={props.title}>
            <label className="flex cursor-pointer items-center gap-2 text-sm">
                <Checkbox checked={props.enabled} onCheckedChange={(v) => props.onToggle(v === true)} />
                {props.toggleLabel}
            </label>
            {props.enabled && (
                <div className="grid gap-4">
                    <FormField label={props.priceLabel} required error={props.priceError}>
                        <Input
                            id={props.priceId}
                            inputMode="decimal"
                            value={props.price}
                            onChange={(e) => props.onPrice(cleanAmount(e.target.value))}
                            placeholder="0.00"
                            className="tabular-nums"
                        />
                    </FormField>
                    <FormField label="Description" error={props.descriptionError} hint={props.descriptionHint}>
                        <Textarea
                            id={props.descriptionId}
                            value={props.description}
                            onChange={(e) => props.onDescription(e.target.value)}
                            rows={3}
                            maxLength={2000}
                        />
                    </FormField>
                    {props.footer && <p className="bg-muted/50 text-muted-foreground rounded-md px-3 py-2 text-xs">{props.footer}</p>}
                </div>
            )}
        </FormSection>
    );
}
