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

interface Category {
    id: number;
    name: string;
    expenses_count: number;
    account_id: number | null;
    account: { id: number; code: string | null; name: string } | null;
}

type AccountOption = { id: number; code: string | null; name: string };

export default function ExpenseCategories({ categories, accounts }: { categories: Category[]; accounts: AccountOption[] }) {
    const [editing, setEditing] = useState<Category | 'new' | null>(null);

    return (
        <AppLayout breadcrumbs={[{ title: 'Expense categories', href: '/organization/expense-categories' }]}>
            <Head title="Expense categories" />

            <OrganizationLayout wide>
                <div className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <HeadingSmall
                            title="Expense categories"
                            description="Group your expenses for reports. Rename freely; a category in use cannot be deleted."
                        />
                        <Button size="sm" className="shrink-0" onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> Add category
                        </Button>
                    </div>

                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Name</th>
                                    <th className="px-4 py-3 font-medium">Posted to account</th>
                                    <th className="px-4 py-3 font-medium">Used by</th>
                                    <th className="px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {categories.length === 0 && (
                                    <tr>
                                        <td colSpan={4} className="text-muted-foreground px-4 py-8 text-center">
                                            No categories yet.
                                        </td>
                                    </tr>
                                )}
                                {categories.map((m) => (
                                    <tr key={m.id}>
                                        <td className="px-4 py-3 font-medium">{m.name}</td>
                                        <td className="px-4 py-3">
                                            {m.account ? [m.account.code, m.account.name].filter(Boolean).join(' · ') : '—'}
                                        </td>
                                        <td className="text-muted-foreground px-4 py-3">{m.expenses_count} expenses</td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                <Button variant="ghost" size="icon" aria-label={`Edit ${m.name}`} onClick={() => setEditing(m)}>
                                                    <Pencil className="size-4" />
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Delete ${m.name}`}
                                                    disabled={m.expenses_count > 0}
                                                    title={m.expenses_count > 0 ? 'Used by expenses' : 'Delete'}
                                                    onClick={() => router.delete(route('expense-categories.destroy', m.id), { preserveScroll: true })}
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

                {editing && <CategoryDialog category={editing === 'new' ? null : editing} accounts={accounts} onClose={() => setEditing(null)} />}
            </OrganizationLayout>
        </AppLayout>
    );
}

function CategoryDialog({ category: mode, accounts, onClose }: { category: Category | null; accounts: AccountOption[]; onClose: () => void }) {
    const { data, setData, post, put, errors, processing } = useForm({
        name: mode?.name ?? '',
        account_id: mode?.account_id ? String(mode.account_id) : '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (mode) put(route('expense-categories.update', mode.id), options);
        else post(route('expense-categories.store'), options);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogTitle>{mode ? `Edit ${mode.name}` : 'Add expense category'}</DialogTitle>
                <DialogDescription>For example "Courier" or "Software subscriptions".</DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="category-name">Name</Label>
                        <Input id="category-name" value={data.name} onChange={(e) => setData('name', e.target.value)} maxLength={60} required />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="account_id">Expense account</Label>
                        <NativeSelect id="account_id" value={data.account_id} onChange={(e) => setData('account_id', e.target.value)}>
                            {!mode && <option value="">Create a new account with this name</option>}
                            {accounts.map((a) => (
                                <option key={a.id} value={a.id}>
                                    {a.code ? `${a.code} · ` : ''}
                                    {a.name}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.account_id} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="secondary" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {mode ? 'Save' : 'Add category'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
