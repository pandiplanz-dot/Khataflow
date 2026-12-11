import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatMoney } from '@/lib/money';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Lock, Pencil, Plus, Search, Trash2 } from 'lucide-react';
import { FormEventHandler, useMemo, useState } from 'react';

interface Account {
    id: number;
    code: string | null;
    name: string;
    type: string;
    sub_type: string;
    system_key: string | null;
    description: string | null;
    is_active: boolean;
    balance: string;
    deletable: boolean;
}

type Types = Record<string, { label: string; normal: string; sub_types: Record<string, string> }>;

export default function Accounts({ accounts, types }: { accounts: Account[]; types: Types }) {
    const can = useCan();
    const [editing, setEditing] = useState<Account | 'new' | null>(null);
    const [search, setSearch] = useState('');

    const groups = useMemo(() => {
        const q = search.trim().toLowerCase();
        const shown = q ? accounts.filter((a) => a.name.toLowerCase().includes(q) || (a.code ?? '').toLowerCase().includes(q)) : accounts;
        return Object.entries(types)
            .map(([type, t]) => ({ type, label: t.label, accounts: shown.filter((a) => a.type === type) }))
            .filter((g) => g.accounts.length > 0);
    }, [accounts, types, search]);

    return (
        <AppLayout breadcrumbs={[{ title: 'Chart of accounts', href: route('accounts.index') }]}>
            <Head title="Chart of accounts" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Chart of accounts"
                        description="Every invoice, bill, payment and expense is posted to these accounts automatically. Open an account to see its transactions."
                    />
                    {can('accounts.manage') && (
                        <Button className="shrink-0" onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> New account
                        </Button>
                    )}
                </div>

                <div className="relative lg:w-80">
                    <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search name or code"
                        className="pl-9"
                        aria-label="Search accounts"
                    />
                </div>

                {groups.length === 0 && <p className="text-muted-foreground text-sm">No accounts match.</p>}

                {groups.map((g) => (
                    <section key={g.type} className="space-y-2">
                        <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">{g.label}</h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm whitespace-nowrap">
                                <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="w-24 px-4 py-2 font-medium">Code</th>
                                        <th className="px-4 py-2 font-medium">Account</th>
                                        <th className="hidden px-4 py-2 font-medium md:table-cell">Section</th>
                                        <th className="px-4 py-2 text-right font-medium">Balance</th>
                                        {can('accounts.manage') && <th className="w-24 px-4 py-2" />}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {g.accounts.map((a) => (
                                        <tr key={a.id} className={a.is_active ? '' : 'text-muted-foreground'}>
                                            <td className="px-4 py-2 font-mono text-xs">{a.code ?? '—'}</td>
                                            <td className="px-4 py-2">
                                                <Link href={route('accounts.show', a.id)} className="font-medium hover:underline">
                                                    {a.name}
                                                </Link>
                                                {a.system_key && (
                                                    <span
                                                        title="Used by automatic postings"
                                                        className="text-muted-foreground ml-2 inline-flex align-middle"
                                                    >
                                                        <Lock className="size-3.5" aria-label="System account" />
                                                    </span>
                                                )}
                                                {!a.is_active && <span className="ml-2 text-xs">(inactive)</span>}
                                            </td>
                                            <td className="text-muted-foreground hidden px-4 py-2 md:table-cell">
                                                {types[a.type].sub_types[a.sub_type]}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                {Number(a.balance) === 0 ? '—' : formatMoney(a.balance)}
                                            </td>
                                            {can('accounts.manage') && (
                                                <td className="px-4 py-2">
                                                    <div className="flex justify-end gap-1">
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Edit ${a.name}`}
                                                            onClick={() => setEditing(a)}
                                                        >
                                                            <Pencil className="size-4" />
                                                        </Button>
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            aria-label={`Delete ${a.name}`}
                                                            disabled={!a.deletable}
                                                            title={a.deletable ? 'Delete' : a.system_key ? 'System account' : 'Has transactions'}
                                                            onClick={() => router.delete(route('accounts.destroy', a.id), { preserveScroll: true })}
                                                        >
                                                            <Trash2 className="size-4 text-red-600" />
                                                        </Button>
                                                    </div>
                                                </td>
                                            )}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                ))}
            </div>

            {editing && <AccountDialog account={editing === 'new' ? null : editing} types={types} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function AccountDialog({ account, types, onClose }: { account: Account | null; types: Types; onClose: () => void }) {
    const { data, setData, post, put, errors, processing } = useForm({
        code: account?.code ?? '',
        name: account?.name ?? '',
        type: account?.type ?? 'expense',
        sub_type: account?.sub_type ?? 'expense',
        description: account?.description ?? '',
        is_active: account?.is_active ?? true,
    });
    const system = !!account?.system_key;

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (account) put(route('accounts.update', account.id), options);
        else post(route('accounts.store'), options);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogTitle>{account ? `Edit ${account.name}` : 'New account'}</DialogTitle>
                <DialogDescription>
                    {system
                        ? 'This account is used by automatic postings. You can rename it, but not change its type.'
                        : 'Choose where the account appears in your reports.'}
                </DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-[7rem_1fr]">
                        <div className="grid gap-1.5">
                            <Label htmlFor="code">Code</Label>
                            <Input id="code" value={data.code} onChange={(e) => setData('code', e.target.value)} maxLength={10} />
                            <InputError message={errors.code} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="name">Name</Label>
                            <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} maxLength={100} required autoFocus />
                            <InputError message={errors.name} />
                        </div>
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="type">Type</Label>
                            <NativeSelect
                                id="type"
                                value={data.type}
                                disabled={system}
                                onChange={(e) =>
                                    setData((d) => ({ ...d, type: e.target.value, sub_type: Object.keys(types[e.target.value].sub_types)[0] }))
                                }
                            >
                                {Object.entries(types).map(([value, t]) => (
                                    <option key={value} value={value}>
                                        {t.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="sub_type">Section</Label>
                            <NativeSelect id="sub_type" value={data.sub_type} disabled={system} onChange={(e) => setData('sub_type', e.target.value)}>
                                {Object.entries(types[data.type].sub_types).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </NativeSelect>
                            <InputError message={errors.sub_type} />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="description">Description</Label>
                        <Textarea
                            id="description"
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                            rows={2}
                            maxLength={500}
                        />
                        <InputError message={errors.description} />
                    </div>
                    {!system && (
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox checked={data.is_active} onCheckedChange={(v) => setData('is_active', v === true)} />
                            Active (inactive accounts can’t be picked for new journals)
                        </label>
                    )}
                    <DialogFooter>
                        <Button type="button" variant="secondary" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {account ? 'Save' : 'Add account'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
