import { FormField, FormSection } from '@/components/form-field';
import HeadingSmall from '@/components/heading-small';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

type SeriesType = 'invoice' | 'payment';

interface Series {
    prefix: string;
    padding: number;
    reset_yearly: boolean;
}

interface Settings {
    round_off_total: boolean;
    invoice_terms: string | null;
    invoice_notes: string | null;
    bank_name: string | null;
    bank_account_name: string | null;
    bank_account_number: string | null;
    bank_ifsc: string | null;
    upi_id: string | null;
}

interface Props {
    series: Record<SeriesType, Series>;
    nextNumbers: Record<SeriesType, string>;
    financialYear: string;
    settings: Settings;
}

const LABELS: Record<SeriesType, string> = { invoice: 'Invoices', payment: 'Payments received' };

export default function InvoiceSettings({ series, nextNumbers, financialYear, settings }: Props) {
    const { data, setData, put, errors, processing } = useForm({
        series: {
            invoice: { ...series.invoice, prefix: series.invoice.prefix ?? '' },
            payment: { ...series.payment, prefix: series.payment.prefix ?? '' },
        },
        round_off_total: settings.round_off_total,
        invoice_terms: settings.invoice_terms ?? '',
        invoice_notes: settings.invoice_notes ?? '',
        bank_name: settings.bank_name ?? '',
        bank_account_name: settings.bank_account_name ?? '',
        bank_account_number: settings.bank_account_number ?? '',
        bank_ifsc: settings.bank_ifsc ?? '',
        upi_id: settings.upi_id ?? '',
    });
    const err = errors as Record<string, string>;

    const setSeries = (type: SeriesType, changes: Partial<Series>) =>
        setData((prev) => ({ ...prev, series: { ...prev.series, [type]: { ...prev.series[type], ...changes } } }));

    // How the first number of a year looks with the settings being edited.
    const example = (s: Series) => `${s.prefix}${s.reset_yearly ? `${financialYear}/` : ''}${'1'.padStart(Number(s.padding) || 1, '0')}`;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('invoice-settings.update'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Invoice settings', href: '/organization/invoice-settings' }]}>
            <Head title="Invoice settings" />

            <OrganizationLayout>
                <form onSubmit={submit} className="space-y-8">
                    <HeadingSmall title="Invoice settings" description="Numbering, rounding and the details printed on every invoice." />

                    <FormSection title="Numbering" description="Changes apply to the next document. Existing numbers never change.">
                        {(['invoice', 'payment'] as SeriesType[]).map((type) => (
                            <div key={type} className="space-y-3 rounded-lg border p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="font-medium">{LABELS[type]}</span>
                                    <span className="text-muted-foreground text-xs">
                                        Format <span className="font-mono">{example(data.series[type])}</span> · next saved{' '}
                                        <span className="font-mono">{nextNumbers[type]}</span>
                                    </span>
                                </div>
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <FormField label="Prefix" error={err[`series.${type}.prefix`]}>
                                        <Input
                                            id={`${type}-prefix`}
                                            value={data.series[type].prefix}
                                            onChange={(e) => setSeries(type, { prefix: e.target.value.slice(0, 20) })}
                                        />
                                    </FormField>
                                    <FormField label="Digits" error={err[`series.${type}.padding`]}>
                                        <Input
                                            id={`${type}-padding`}
                                            type="number"
                                            min={1}
                                            max={8}
                                            value={data.series[type].padding}
                                            onChange={(e) => setSeries(type, { padding: Number(e.target.value) })}
                                        />
                                    </FormField>
                                </div>
                                <label className="flex cursor-pointer items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={data.series[type].reset_yearly}
                                        onCheckedChange={(v) => setSeries(type, { reset_yearly: v === true })}
                                    />
                                    Include the financial year and restart at 1 every year
                                </label>
                            </div>
                        ))}
                    </FormSection>

                    <FormSection title="Totals">
                        <label className="flex cursor-pointer items-start gap-2 text-sm">
                            <Checkbox
                                className="mt-0.5"
                                checked={data.round_off_total}
                                onCheckedChange={(v) => setData('round_off_total', v === true)}
                            />
                            <span>
                                Round invoice totals to the nearest rupee
                                <span className="text-muted-foreground block text-xs">The difference is shown as a "Round off" line.</span>
                            </span>
                        </label>
                    </FormSection>

                    <FormSection title="Defaults for new invoices">
                        <FormField label="Customer notes" error={errors.invoice_notes}>
                            <Textarea
                                id="invoice_notes"
                                value={data.invoice_notes}
                                onChange={(e) => setData('invoice_notes', e.target.value)}
                                rows={2}
                                placeholder="Thank you for your business."
                            />
                        </FormField>
                        <FormField label="Terms & conditions" error={errors.invoice_terms}>
                            <Textarea
                                id="invoice_terms"
                                value={data.invoice_terms}
                                onChange={(e) => setData('invoice_terms', e.target.value)}
                                rows={4}
                                placeholder="Goods once sold will not be taken back. Interest at 18% p.a. on payments after the due date."
                            />
                        </FormField>
                    </FormSection>

                    <FormSection title="Bank details" description="Printed on invoices so customers know where to pay.">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Account holder name" error={errors.bank_account_name}>
                                <Input
                                    id="bank_account_name"
                                    value={data.bank_account_name}
                                    onChange={(e) => setData('bank_account_name', e.target.value)}
                                />
                            </FormField>
                            <FormField label="Bank name" error={errors.bank_name}>
                                <Input id="bank_name" value={data.bank_name} onChange={(e) => setData('bank_name', e.target.value)} />
                            </FormField>
                            <FormField label="Account number" error={errors.bank_account_number}>
                                <Input
                                    id="bank_account_number"
                                    inputMode="numeric"
                                    value={data.bank_account_number}
                                    onChange={(e) => setData('bank_account_number', e.target.value.replace(/\D/g, '').slice(0, 20))}
                                />
                            </FormField>
                            <FormField label="IFSC" error={errors.bank_ifsc}>
                                <Input
                                    id="bank_ifsc"
                                    value={data.bank_ifsc}
                                    onChange={(e) => setData('bank_ifsc', e.target.value.toUpperCase().slice(0, 11))}
                                />
                            </FormField>
                            <FormField label="UPI ID" error={errors.upi_id} className="sm:col-span-2">
                                <Input
                                    id="upi_id"
                                    value={data.upi_id}
                                    onChange={(e) => setData('upi_id', e.target.value.trim())}
                                    placeholder="business@okhdfcbank"
                                />
                            </FormField>
                        </div>
                    </FormSection>

                    <Button type="submit" disabled={processing}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Save settings
                    </Button>
                </form>
            </OrganizationLayout>
        </AppLayout>
    );
}
