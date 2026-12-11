import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Pause, Pencil, Play, Square, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface Props {
    profile: {
        id: number;
        profile_name: string;
        status: string;
        after_create: string;
        total: string;
        occurrences: number;
        last_error: string | null;
        customer_notes: string | null;
        customer: { id: number; display_name: string; email: string | null } | null;
        frequency: string;
        start_date: string;
        end_date: string | null;
        next_run_date: string | null;
        last_run_date: string | null;
        payment_term: string | null;
        items: { id: number; name: string; quantity: string; rate: string; discount_percent: string; tax_preference: string }[];
    };
    upcoming: string[];
    afterCreate: Record<string, string>;
    invoices: {
        id: number;
        invoice_number: string;
        invoice_date: string;
        due_date: string;
        total: string;
        balance_due: string;
        display_status: string;
    }[];
}

export default function RecurringShow({ profile, upcoming, afterCreate, invoices }: Props) {
    const can = useCan();
    const manage = can('invoices.create');
    const [confirm, setConfirm] = useState<'stop' | 'delete' | null>(null);
    const ended = profile.status === 'stopped' || profile.status === 'completed';

    const setStatus = (action: 'pause' | 'resume' | 'stop') =>
        router.post(route('recurring-invoices.status', profile.id), { action }, { preserveScroll: true });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Recurring invoices', href: route('recurring-invoices.index') },
                { title: profile.profile_name, href: route('recurring-invoices.show', profile.id) },
            ]}
        >
            <Head title={profile.profile_name} />
            <div className="space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="flex items-center gap-3 text-xl font-semibold tracking-tight">
                            {profile.profile_name} <InvoiceStatusBadge status={profile.status} />
                        </h1>
                        <p className="text-muted-foreground text-sm">
                            {profile.customer?.display_name} · {profile.frequency} · {formatMoney(profile.total)} per invoice
                        </p>
                    </div>
                    {manage && (
                        <div className="flex flex-wrap gap-2">
                            {!ended && profile.status !== 'paused' && (
                                <Button variant="outline" onClick={() => setStatus('pause')}>
                                    <Pause className="size-4" /> Pause
                                </Button>
                            )}
                            {profile.status === 'paused' && (
                                <Button variant="outline" onClick={() => setStatus('resume')}>
                                    <Play className="size-4" /> Resume
                                </Button>
                            )}
                            {!ended && (
                                <Button variant="outline" onClick={() => setConfirm('stop')}>
                                    <Square className="size-4" /> Stop
                                </Button>
                            )}
                            {profile.status !== 'stopped' && (
                                <Button asChild>
                                    <Link href={route('recurring-invoices.edit', profile.id)}>
                                        <Pencil className="size-4" /> Edit
                                    </Link>
                                </Button>
                            )}
                            {invoices.length === 0 && (
                                <Button variant="ghost" size="icon" onClick={() => setConfirm('delete')} aria-label="Delete profile">
                                    <Trash2 className="size-4" />
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                {profile.last_error && (
                    <p
                        role="alert"
                        className="flex max-w-3xl items-start gap-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200"
                    >
                        <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                        <span>
                            The last run had a problem: {profile.last_error}. It is tried again on the next daily run; edit the profile if an item or
                            tax rate was removed.
                        </span>
                    </p>
                )}

                <dl className="grid max-w-4xl gap-4 rounded-lg border p-4 text-sm sm:grid-cols-3">
                    <Detail label="Next invoice" value={profile.next_run_date ? formatDate(profile.next_run_date) : '—'} />
                    <Detail label="Last invoice" value={profile.last_run_date ? formatDate(profile.last_run_date) : '—'} />
                    <Detail label="Invoices made" value={String(invoices.length)} />
                    <Detail label="Started" value={formatDate(profile.start_date)} />
                    <Detail label="Ends" value={profile.end_date ? formatDate(profile.end_date) : 'Never'} />
                    <Detail label="Payment terms" value={profile.payment_term ?? 'Due on the invoice date'} />
                    <Detail label="When made" value={afterCreate[profile.after_create] ?? profile.after_create} className="sm:col-span-2" />
                    {upcoming.length > 0 && <Detail label="Coming up" value={upcoming.map(formatDate).join(', ')} />}
                </dl>

                <section className="max-w-4xl space-y-2">
                    <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Items on each invoice</h2>
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <tbody className="divide-y">
                                {profile.items.map((l) => (
                                    <tr key={l.id}>
                                        <td className="px-4 py-2">{l.name}</td>
                                        <td className="px-4 py-2 text-right tabular-nums">{Number(l.quantity)}</td>
                                        <td className="px-4 py-2 text-right tabular-nums">× {formatMoney(l.rate)}</td>
                                        <td className="text-muted-foreground px-4 py-2 text-right">
                                            {Number(l.discount_percent) > 0 ? `${Number(l.discount_percent)}% off` : ''}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="max-w-4xl space-y-2">
                    <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Invoices made</h2>
                    {invoices.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border border-dashed px-4 py-6 text-sm">
                            None yet. {profile.next_run_date ? `The first is made on ${formatDate(profile.next_run_date)}.` : ''}
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm whitespace-nowrap">
                                <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Date</th>
                                        <th className="px-4 py-2 font-medium">Invoice #</th>
                                        <th className="px-4 py-2 font-medium">Due</th>
                                        <th className="px-4 py-2 font-medium">Status</th>
                                        <th className="px-4 py-2 text-right font-medium">Amount</th>
                                        <th className="px-4 py-2 text-right font-medium">Balance</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {invoices.map((i) => (
                                        <tr key={i.id}>
                                            <td className="px-4 py-2">{formatDate(i.invoice_date)}</td>
                                            <td className="px-4 py-2">
                                                <Link href={route('invoices.show', i.id)} className="font-medium hover:underline">
                                                    {i.invoice_number}
                                                </Link>
                                            </td>
                                            <td className="px-4 py-2">{formatDate(i.due_date)}</td>
                                            <td className="px-4 py-2">
                                                <InvoiceStatusBadge status={i.display_status} />
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">{formatMoney(i.total)}</td>
                                            <td className="px-4 py-2 text-right tabular-nums">{formatMoney(i.balance_due)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>

            <Dialog open={confirm !== null} onOpenChange={(o) => !o && setConfirm(null)}>
                <DialogContent>
                    <DialogTitle>{confirm === 'stop' ? `Stop ${profile.profile_name}?` : `Delete ${profile.profile_name}?`}</DialogTitle>
                    <DialogDescription>
                        {confirm === 'stop'
                            ? 'No more invoices will be made. Invoices already made are kept. A stopped profile cannot be restarted.'
                            : 'The profile is removed. It has not made any invoices.'}
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                if (confirm === 'stop') setStatus('stop');
                                else router.delete(route('recurring-invoices.destroy', profile.id));
                                setConfirm(null);
                            }}
                        >
                            {confirm === 'stop' ? 'Stop profile' : 'Delete profile'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function Detail({ label, value, className }: { label: string; value: string; className?: string }) {
    return (
        <div className={className}>
            <dt className="text-muted-foreground text-xs">{label}</dt>
            <dd className="font-medium">{value}</dd>
        </div>
    );
}
