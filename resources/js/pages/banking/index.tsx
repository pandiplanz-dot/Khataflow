import { FormField } from '@/components/form-field';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatMoney } from '@/lib/money';
import { Head, Link, useForm } from '@inertiajs/react';
import { Landmark, Plus } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

export interface BankAccount {
    id: number;
    code: string | null;
    name: string;
    bank_name: string | null;
    bank_account_number: string | null;
    bank_ifsc: string | null;
}

interface Row extends BankAccount {
    is_active: boolean;
    book_balance: string;
    statement_balance: string | null;
    to_reconcile: number;
}

export default function Banking({ accounts }: { accounts: Row[] }) {
    const can = useCan();
    const [adding, setAdding] = useState(false);

    return (
        <AppLayout breadcrumbs={[{ title: 'Banking', href: route('banking.index') }]}>
            <Head title="Banking" />
            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading title="Banking" description="Import bank statements and match them with what is in your books." />
                    {can('banking.reconcile') && (
                        <Button onClick={() => setAdding(true)}>
                            <Plus className="size-4" /> Add bank account
                        </Button>
                    )}
                </div>

                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {accounts.map((a) => (
                        <Link
                            key={a.id}
                            href={route('banking.show', a.id)}
                            className="hover:border-primary/40 space-y-4 rounded-xl border p-5 transition-colors"
                        >
                            <div className="flex items-start gap-3">
                                <Landmark className="text-muted-foreground mt-0.5 size-5" />
                                <div className="min-w-0">
                                    <div className="truncate font-medium">{a.name}</div>
                                    <div className="text-muted-foreground truncate text-xs">
                                        {[a.bank_name, a.bank_account_number && `A/c ••${a.bank_account_number.slice(-4)}`, a.bank_ifsc]
                                            .filter(Boolean)
                                            .join(' · ') || 'No bank details yet'}
                                    </div>
                                </div>
                            </div>
                            <dl className="grid grid-cols-2 gap-3 text-sm">
                                <div>
                                    <dt className="text-muted-foreground text-xs">In your books</dt>
                                    <dd className="font-semibold tabular-nums">{formatMoney(a.book_balance)}</dd>
                                </div>
                                <div>
                                    <dt className="text-muted-foreground text-xs">Per bank statement</dt>
                                    <dd className="font-semibold tabular-nums">
                                        {a.statement_balance === null ? '—' : formatMoney(a.statement_balance)}
                                    </dd>
                                </div>
                            </dl>
                            <div className="text-muted-foreground text-xs">
                                {a.statement_balance === null
                                    ? 'No statement imported'
                                    : a.to_reconcile > 0
                                      ? `${a.to_reconcile} statement line${a.to_reconcile === 1 ? '' : 's'} to reconcile`
                                      : 'All statement lines reconciled'}
                            </div>
                        </Link>
                    ))}
                </div>
            </div>
            {adding && <BankAccountDialog onClose={() => setAdding(false)} />}
        </AppLayout>
    );
}

export function BankAccountDialog({ account, onClose }: { account?: BankAccount; onClose: () => void }) {
    const { data, setData, post, put, errors, processing } = useForm({
        name: account?.name ?? '',
        code: account?.code ?? '',
        bank_name: account?.bank_name ?? '',
        bank_account_number: account?.bank_account_number ?? '',
        bank_ifsc: account?.bank_ifsc ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (account) put(route('banking.update', account.id), options);
        else post(route('banking.store'), options);
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent>
                <DialogTitle>{account ? `Edit ${account.name}` : 'Add bank account'}</DialogTitle>
                <DialogDescription>It is added to your chart of accounts as a bank account.</DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <FormField label="Account name" required error={errors.name} hint="As you want it in reports, e.g. HDFC Current A/c.">
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} autoFocus />
                    </FormField>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Bank" error={errors.bank_name}>
                            <Input id="bank_name" value={data.bank_name} onChange={(e) => setData('bank_name', e.target.value)} />
                        </FormField>
                        <FormField label="Account code" error={errors.code}>
                            <Input id="code" value={data.code} onChange={(e) => setData('code', e.target.value)} />
                        </FormField>
                        <FormField label="Account number" error={errors.bank_account_number}>
                            <Input
                                id="bank_account_number"
                                value={data.bank_account_number}
                                onChange={(e) => setData('bank_account_number', e.target.value)}
                                inputMode="numeric"
                            />
                        </FormField>
                        <FormField label="IFSC" error={errors.bank_ifsc}>
                            <Input
                                id="bank_ifsc"
                                value={data.bank_ifsc}
                                onChange={(e) => setData('bank_ifsc', e.target.value.toUpperCase())}
                                maxLength={11}
                            />
                        </FormField>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button disabled={processing}>{account ? 'Save' : 'Add account'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
