import { FormField, FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { today } from '@/lib/invoice-math';
import { cleanAmount, formatMoney } from '@/lib/money';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler } from 'react';

interface AccountOption {
    id: number;
    code: string | null;
    name: string;
    type: string;
}

type Line = { key: number; account_id: string; description: string; debit: string; credit: string };

let nextKey = 1;
const blank = (): Line => ({ key: nextKey++, account_id: '', description: '', debit: '', credit: '' });
const paise = (v: string) => Math.round(Number(v || 0) * 100);

export default function JournalForm({
    accounts,
    types,
    nextNumber,
}: {
    accounts: AccountOption[];
    types: Record<string, string>;
    nextNumber: string;
}) {
    const { data, setData, post, errors, processing } = useForm({
        entry_date: today(),
        reference: '',
        narration: '',
        lines: [blank(), blank()] as Line[],
    });

    const debit = data.lines.reduce((s, l) => s + paise(l.debit), 0);
    const credit = data.lines.reduce((s, l) => s + paise(l.credit), 0);
    const difference = debit - credit;

    const setLine = (i: number, patch: Partial<Line>) => setData((d) => ({ ...d, lines: d.lines.map((l, j) => (j === i ? { ...l, ...patch } : l)) }));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('journals.store'), { preserveScroll: true });
    };

    const err = errors as Record<string, string>;
    const grouped = Object.entries(types).map(([type, label]) => ({ label, accounts: accounts.filter((a) => a.type === type) }));

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Manual journals', href: route('journals.index') },
                { title: 'New journal', href: '#' },
            ]}
        >
            <Head title="New journal" />

            <form onSubmit={submit} className="space-y-8 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">New journal</h1>
                    <p className="text-muted-foreground text-sm">Will be saved as {nextNumber}. Total debits must equal total credits.</p>
                </div>

                <FormSection title="Details">
                    <div className="grid max-w-4xl gap-4 sm:grid-cols-3">
                        <FormField label="Date" required error={errors.entry_date}>
                            <Input
                                id="entry_date"
                                type="date"
                                value={data.entry_date}
                                onChange={(e) => setData('entry_date', e.target.value)}
                                required
                            />
                        </FormField>
                        <FormField label="Reference" error={errors.reference}>
                            <Input id="reference" value={data.reference} onChange={(e) => setData('reference', e.target.value)} maxLength={60} />
                        </FormField>
                        <FormField label="Notes" required error={errors.narration} className="sm:col-span-3">
                            <Textarea
                                id="narration"
                                value={data.narration}
                                onChange={(e) => setData('narration', e.target.value)}
                                rows={2}
                                maxLength={500}
                                placeholder="e.g. Capital introduced by the owner"
                                required
                            />
                        </FormField>
                    </div>
                </FormSection>

                <FormSection
                    title="Lines"
                    description="Receivable and payable accounts are not listed: their balances come from invoices, bills and payments."
                >
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full min-w-[720px] text-sm">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Account</th>
                                    <th className="px-3 py-2 font-medium">Description</th>
                                    <th className="w-36 px-3 py-2 text-right font-medium">Debit (₹)</th>
                                    <th className="w-36 px-3 py-2 text-right font-medium">Credit (₹)</th>
                                    <th className="w-10 px-3 py-2" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {data.lines.map((l, i) => (
                                    <tr key={l.key} className="align-top">
                                        <td className="px-3 py-2">
                                            <NativeSelect
                                                aria-label={`Account for line ${i + 1}`}
                                                value={l.account_id}
                                                onChange={(e) => setLine(i, { account_id: e.target.value })}
                                            >
                                                <option value="">Choose an account</option>
                                                {grouped.map((g) => (
                                                    <optgroup key={g.label} label={g.label}>
                                                        {g.accounts.map((a) => (
                                                            <option key={a.id} value={a.id}>
                                                                {a.code ? `${a.code} · ` : ''}
                                                                {a.name}
                                                            </option>
                                                        ))}
                                                    </optgroup>
                                                ))}
                                            </NativeSelect>
                                            <InputError message={err[`lines.${i}.account_id`]} />
                                        </td>
                                        <td className="px-3 py-2">
                                            <Input
                                                aria-label={`Description for line ${i + 1}`}
                                                value={l.description}
                                                onChange={(e) => setLine(i, { description: e.target.value })}
                                                maxLength={255}
                                            />
                                        </td>
                                        <td className="px-3 py-2">
                                            <Input
                                                aria-label={`Debit for line ${i + 1}`}
                                                inputMode="decimal"
                                                className="text-right tabular-nums"
                                                value={l.debit}
                                                onChange={(e) =>
                                                    setLine(i, { debit: cleanAmount(e.target.value), credit: e.target.value ? '' : l.credit })
                                                }
                                            />
                                            <InputError message={err[`lines.${i}.debit`]} />
                                        </td>
                                        <td className="px-3 py-2">
                                            <Input
                                                aria-label={`Credit for line ${i + 1}`}
                                                inputMode="decimal"
                                                className="text-right tabular-nums"
                                                value={l.credit}
                                                onChange={(e) =>
                                                    setLine(i, { credit: cleanAmount(e.target.value), debit: e.target.value ? '' : l.debit })
                                                }
                                            />
                                            <InputError message={err[`lines.${i}.credit`]} />
                                        </td>
                                        <td className="px-3 py-2">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Remove line ${i + 1}`}
                                                disabled={data.lines.length <= 2}
                                                onClick={() => setData((d) => ({ ...d, lines: d.lines.filter((_, j) => j !== i) }))}
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                            <tfoot className="border-t font-semibold">
                                <tr>
                                    <td className="px-3 py-2" colSpan={2}>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => setData((d) => ({ ...d, lines: [...d.lines, blank()] }))}
                                        >
                                            <Plus className="size-4" /> Add line
                                        </Button>
                                    </td>
                                    <td className="px-3 py-2 text-right tabular-nums">{formatMoney(debit / 100)}</td>
                                    <td className="px-3 py-2 text-right tabular-nums">{formatMoney(credit / 100)}</td>
                                    <td />
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    {difference !== 0 && (
                        <p className="text-sm text-red-600 dark:text-red-400">
                            Out of balance by {formatMoney(Math.abs(difference) / 100)} ({difference > 0 ? 'more debit' : 'more credit'}).
                        </p>
                    )}
                    <InputError message={err.lines} />
                </FormSection>

                <div className="flex items-center gap-3 border-t pt-6">
                    <Button type="submit" disabled={processing || difference !== 0 || debit === 0}>
                        {processing && <LoaderCircle className="size-4 animate-spin" />}
                        Save journal
                    </Button>
                    <Button variant="ghost" asChild>
                        <Link href={route('journals.index')}>Cancel</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
