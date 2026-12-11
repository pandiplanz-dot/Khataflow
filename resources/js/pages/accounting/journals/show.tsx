import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    journal: {
        id: number;
        journal_number: string | null;
        entry_date: string;
        reference: string | null;
        narration: string | null;
        is_manual: boolean;
        source: { label: string; route: string; id: number | null };
        created_by: string | null;
        total: string;
        lines: {
            id: number;
            account: { id: number; code: string | null; name: string };
            contact: string | null;
            description: string | null;
            debit: string | null;
            credit: string | null;
        }[];
    };
}

export default function JournalShow({ journal }: Props) {
    const can = useCan();
    const [confirming, setConfirming] = useState(false);
    const title = journal.journal_number ?? `${journal.source.label} entry`;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Manual journals', href: route('journals.index') },
                { title, href: route('journals.show', journal.id) },
            ]}
        >
            <Head title={title} />

            <div className="max-w-4xl space-y-6 px-4 py-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {formatDate(journal.entry_date)}
                            {journal.reference && ` · Ref ${journal.reference}`}
                            {journal.created_by && ` · by ${journal.created_by}`}
                        </p>
                        {journal.narration && <p className="mt-2 text-sm">{journal.narration}</p>}
                        {!journal.is_manual && (
                            <p className="mt-2 text-sm">
                                Posted automatically from{' '}
                                <Link
                                    href={journal.source.id ? route(journal.source.route, journal.source.id) : route(journal.source.route)}
                                    className="underline"
                                >
                                    this {journal.source.label.toLowerCase()}
                                </Link>
                                .
                            </p>
                        )}
                    </div>
                    {journal.is_manual && can('journals.delete') && (
                        <Button variant="outline" size="sm" className="text-red-600" onClick={() => setConfirming(true)}>
                            <Trash2 className="size-4" /> Delete
                        </Button>
                    )}
                </div>

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm whitespace-nowrap">
                        <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                            <tr>
                                <th className="px-4 py-2 font-medium">Account</th>
                                <th className="px-4 py-2 font-medium">Details</th>
                                <th className="px-4 py-2 text-right font-medium">Debit</th>
                                <th className="px-4 py-2 text-right font-medium">Credit</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {journal.lines.map((l) => (
                                <tr key={l.id}>
                                    <td className="px-4 py-2">
                                        <Link href={route('accounts.show', l.account.id)} className="font-medium hover:underline">
                                            {l.account.code && <span className="text-muted-foreground mr-1 font-mono text-xs">{l.account.code}</span>}
                                            {l.account.name}
                                        </Link>
                                    </td>
                                    <td className="text-muted-foreground px-4 py-2">
                                        {[l.description, l.contact].filter(Boolean).join(' · ') || '—'}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(l.debit)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(l.credit)}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot className="border-t font-semibold">
                            <tr>
                                <td className="px-4 py-2" colSpan={2}>
                                    Total
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">{formatMoney(journal.total)}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{formatMoney(journal.total)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>Delete {journal.journal_number}?</DialogTitle>
                    <DialogDescription>Its debits and credits are removed from every account and report. This cannot be undone.</DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button variant="destructive" onClick={() => router.delete(route('journals.destroy', journal.id))}>
                            Delete journal
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
