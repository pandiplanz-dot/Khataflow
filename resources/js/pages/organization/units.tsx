import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface UnitRow {
    id: number;
    name: string;
    uqc: string;
    items_count: number;
}

type Editing = UnitRow | 'new' | null;

export default function Units({ units, uqcs }: { units: UnitRow[]; uqcs: Record<string, string> }) {
    const [editing, setEditing] = useState<Editing>(null);

    return (
        <AppLayout breadcrumbs={[{ title: 'Units', href: '/organization/units' }]}>
            <Head title="Units" />

            <OrganizationLayout wide>
                <div className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <HeadingSmall
                            title="Units"
                            description="Units of measure for items. Each maps to a GST unit code (UQC) that is reported in your GST returns."
                        />
                        <Button size="sm" className="shrink-0" onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> Add unit
                        </Button>
                    </div>

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Unit</th>
                                    <th className="px-4 py-3 font-medium">GST unit code</th>
                                    <th className="px-4 py-3 font-medium">Used by</th>
                                    <th className="px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {units.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="text-muted-foreground px-4 py-8 text-center">
                                            No units yet.
                                        </td>
                                    </tr>
                                )}
                                {units.map((u) => (
                                    <tr key={u.id}>
                                        <td className="px-4 py-3 font-medium">{u.name}</td>
                                        <td className="text-muted-foreground px-4 py-3">
                                            <span className="font-mono text-xs">{u.uqc}</span> · {uqcs[u.uqc] ?? 'Unknown'}
                                        </td>
                                        <td className="text-muted-foreground px-4 py-3">{u.items_count} items</td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                <Button variant="ghost" size="icon" aria-label={`Edit ${u.name}`} onClick={() => setEditing(u)}>
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Delete ${u.name}`}
                                                    disabled={u.items_count > 0}
                                                    title={u.items_count > 0 ? 'In use by items' : 'Delete'}
                                                    onClick={() => router.delete(route('units.destroy', u.id), { preserveScroll: true })}
                                                >
                                                    <Trash2 className="size-4 text-red-600" />
                                                </Button>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                {editing && <UnitDialog unit={editing === 'new' ? null : editing} uqcs={uqcs} onClose={() => setEditing(null)} />}
            </OrganizationLayout>
        </AppLayout>
    );
}

function UnitDialog({ unit, uqcs, onClose }: { unit: UnitRow | null; uqcs: Record<string, string>; onClose: () => void }) {
    const { data, setData, post, put, errors, processing } = useForm({ name: unit?.name ?? '', uqc: unit?.uqc ?? 'NOS' });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (unit) put(route('units.update', unit.id), options);
        else post(route('units.store'), options);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogTitle>{unit ? `Edit ${unit.name}` : 'Add unit'}</DialogTitle>
                <DialogDescription>For example "Dozen" with code DOZ. Pick "OTH" if no code fits.</DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="unit-name">Name</Label>
                            <Input id="unit-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="unit-uqc">GST unit code</Label>
                            <NativeSelect id="unit-uqc" value={data.uqc} onChange={(e) => setData('uqc', e.target.value)}>
                                {Object.entries(uqcs).map(([code, label]) => (
                                    <option key={code} value={code}>
                                        {code} · {label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.uqc} />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="secondary" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {unit ? 'Save' : 'Add unit'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
