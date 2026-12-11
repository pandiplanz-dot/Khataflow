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
import { Head, router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Star, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Term {
    id: number;
    name: string;
    days: number;
    is_default: boolean;
    contacts_count: number;
}

type Editing = Term | 'new' | null;

export default function PaymentTerms({ terms }: { terms: Term[] }) {
    const [editing, setEditing] = useState<Editing>(null);

    return (
        <AppLayout breadcrumbs={[{ title: 'Payment terms', href: '/organization/payment-terms' }]}>
            <Head title="Payment terms" />

            <OrganizationLayout wide>
                <div className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <HeadingSmall title="Payment terms" description="How many days customers get to pay. The default is picked for new customers." />
                        <Button size="sm" onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> Add term
                        </Button>
                    </div>

                    <div className="overflow-hidden rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Name</th>
                                    <th className="px-4 py-3 font-medium">Due after</th>
                                    <th className="px-4 py-3 font-medium">Used by</th>
                                    <th className="px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {terms.map((t) => (
                                    <tr key={t.id}>
                                        <td className="px-4 py-3 font-medium">
                                            <span className="flex items-center gap-2">
                                                {t.name}
                                                {t.is_default && <Badge variant="secondary">Default</Badge>}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">{t.days === 0 ? 'Same day' : `${t.days} days`}</td>
                                        <td className="px-4 py-3 text-muted-foreground">{t.contacts_count} contacts</td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                {!t.is_default && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Make ${t.name} the default`}
                                                        title="Make default"
                                                        onClick={() =>
                                                            router.put(route('payment-terms.update', t.id), { name: t.name, days: t.days, is_default: true }, { preserveScroll: true })
                                                        }
                                                    >
                                                        <Star className="size-4" />
                                                    </Button>
                                                )}
                                                <Button variant="ghost" size="icon" aria-label={`Edit ${t.name}`} onClick={() => setEditing(t)}>
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Delete ${t.name}`}
                                                    disabled={t.contacts_count > 0}
                                                    title={t.contacts_count > 0 ? 'In use by contacts' : 'Delete'}
                                                    onClick={() => router.delete(route('payment-terms.destroy', t.id), { preserveScroll: true })}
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

                {editing && <TermDialog term={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
            </OrganizationLayout>
        </AppLayout>
    );
}

function TermDialog({ term, onClose }: { term: Term | null; onClose: () => void }) {
    const { data, setData, post, put, errors, processing } = useForm({
        name: term?.name ?? '',
        days: term ? String(term.days) : '',
        is_default: term?.is_default ?? false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (term) put(route('payment-terms.update', term.id), options);
        else post(route('payment-terms.store'), options);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogTitle>{term ? `Edit ${term.name}` : 'Add payment term'}</DialogTitle>
                <DialogDescription>For example "Net 7" with 7 days.</DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="term-name">Name</Label>
                            <Input id="term-name" value={data.name} onChange={(e) => setData('name', e.target.value)} required />
                            <InputError message={errors.name} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="term-days">Days</Label>
                            <Input
                                id="term-days"
                                inputMode="numeric"
                                value={data.days}
                                onChange={(e) => setData('days', e.target.value.replace(/\D/g, '').slice(0, 3))}
                                required
                            />
                            <InputError message={errors.days} />
                        </div>
                    </div>
                    <label className="flex cursor-pointer items-center gap-2 text-sm">
                        <Checkbox checked={data.is_default} onCheckedChange={(v) => setData('is_default', v === true)} />
                        Use as default for new customers
                    </label>
                    <DialogFooter>
                        <Button type="button" variant="secondary" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {term ? 'Save' : 'Add term'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
