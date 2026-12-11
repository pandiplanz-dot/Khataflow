import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { formatPercent } from '@/lib/money';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Star, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Rate {
    id: number;
    name: string;
    rate: string;
    is_default: boolean;
    items_count: number;
}

type Editing = Rate | 'new' | null;

export default function TaxRates({ rates }: { rates: Rate[] }) {
    const [editing, setEditing] = useState<Editing>(null);

    return (
        <AppLayout breadcrumbs={[{ title: 'Taxes', href: '/organization/tax-rates' }]}>
            <Head title="Taxes" />

            <OrganizationLayout wide>
                <div className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <HeadingSmall
                            title="Tax rates"
                            description="GST rates you can give items. Within your state a rate splits into equal CGST and SGST; across states it is charged as IGST."
                        />
                        <Button size="sm" className="shrink-0" onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> Add rate
                        </Button>
                    </div>

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Name</th>
                                    <th className="px-4 py-3 font-medium">IGST</th>
                                    <th className="px-4 py-3 font-medium">CGST + SGST</th>
                                    <th className="px-4 py-3 font-medium">Used by</th>
                                    <th className="px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rates.length === 0 && (
                                    <tr>
                                        <td colSpan={5} className="text-muted-foreground px-4 py-8 text-center">
                                            No tax rates yet.
                                        </td>
                                    </tr>
                                )}
                                {rates.map((r) => {
                                    const half = Number(r.rate) / 2;
                                    return (
                                        <tr key={r.id}>
                                            <td className="px-4 py-3 font-medium">
                                                <span className="flex items-center gap-2">
                                                    {r.name}
                                                    {r.is_default && <Badge variant="secondary">Default</Badge>}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3">{formatPercent(r.rate)}</td>
                                            <td className="text-muted-foreground px-4 py-3">
                                                {formatPercent(half)} + {formatPercent(half)}
                                            </td>
                                            <td className="text-muted-foreground px-4 py-3">{r.items_count} items</td>
                                            <td className="px-4 py-3">
                                                <div className="flex justify-end gap-1">
                                                    {!r.is_default && (
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Make ${r.name} the default`}
                                                            title="Make default"
                                                            onClick={() =>
                                                                router.put(
                                                                    route('tax-rates.update', r.id),
                                                                    { name: r.name, rate: r.rate, is_default: true },
                                                                    { preserveScroll: true },
                                                                )
                                                            }
                                                        >
                                                            <Star className="size-4" />
                                                        </Button>
                                                    )}
                                                    <Button variant="ghost" size="icon" aria-label={`Edit ${r.name}`} onClick={() => setEditing(r)}>
                                                        <Pencil className="size-4" />
                                                    </Button>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Delete ${r.name}`}
                                                        disabled={r.items_count > 0}
                                                        title={r.items_count > 0 ? 'In use by items' : 'Delete'}
                                                        onClick={() => router.delete(route('tax-rates.destroy', r.id), { preserveScroll: true })}
                                                    >
                                                        <Trash2 className="size-4 text-red-600" />
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                    <p className="text-muted-foreground text-xs">
                        Changing a rate affects new invoices only. Invoices keep the rate they were created with.
                    </p>
                </div>

                {editing && <RateDialog rate={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
            </OrganizationLayout>
        </AppLayout>
    );
}

function RateDialog({ rate, onClose }: { rate: Rate | null; onClose: () => void }) {
    const { data, setData, post, put, errors, processing } = useForm({
        name: rate?.name ?? '',
        rate: rate ? String(Number(rate.rate)) : '',
        is_default: rate?.is_default ?? false,
    });

    const onRateChange = (value: string) => {
        const clean = value.replace(/[^\d.]/g, '').replace(/(\..*)\./g, '$1');
        // Suggest a name while the user hasn't typed their own.
        const autoName = !data.name || /^GST [\d.]+%$/.test(data.name);
        setData((prev) => ({ ...prev, rate: clean, name: autoName && clean ? `GST ${clean}%` : prev.name }));
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (rate) put(route('tax-rates.update', rate.id), options);
        else post(route('tax-rates.store'), options);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogTitle>{rate ? `Edit ${rate.name}` : 'Add tax rate'}</DialogTitle>
                <DialogDescription>Enter the total GST percentage. CGST and SGST are worked out as half each.</DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="rate-rate">Rate (%)</Label>
                            <Input id="rate-rate" inputMode="decimal" value={data.rate} onChange={(e) => onRateChange(e.target.value)} required />
                            <InputError message={errors.rate} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="rate-name">Name</Label>
                            <Input id="rate-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                            <InputError message={errors.name} />
                        </div>
                    </div>
                    <label className="flex cursor-pointer items-center gap-2 text-sm">
                        <Checkbox checked={data.is_default} onCheckedChange={(v) => setData('is_default', v === true)} />
                        Use as default for new items
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="secondary" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {rate ? 'Save' : 'Add rate'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
