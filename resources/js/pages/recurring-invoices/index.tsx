import Heading from '@/components/heading';
import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, Plus, Repeat } from 'lucide-react';

interface Row {
    id: number;
    profile_name: string;
    customer: string | null;
    frequency: string;
    next_run_date: string | null;
    last_run_date: string | null;
    status: string;
    total: string;
    invoices_count: number;
    has_error: boolean;
}

type Status = 'all' | 'active' | 'paused' | 'stopped' | 'completed';

const TABS: { value: Status; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'paused', label: 'Paused' },
    { value: 'stopped', label: 'Stopped' },
    { value: 'completed', label: 'Completed' },
];

export default function RecurringIndex({ profiles, filters }: { profiles: Paginated<Row>; filters: { status: Status } }) {
    const can = useCan();

    return (
        <AppLayout breadcrumbs={[{ title: 'Recurring invoices', href: route('recurring-invoices.index') }]}>
            <Head title="Recurring invoices" />
            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading title="Recurring invoices" description="Invoices made automatically on a schedule, e.g. monthly rent or a yearly AMC." />
                    {can('invoices.create') && (
                        <Button asChild className="shrink-0">
                            <Link href={route('recurring-invoices.create')}>
                                <Plus className="size-4" /> New profile
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap gap-1 self-start rounded-lg border p-1" role="tablist" aria-label="Status">
                    {TABS.map((t) => (
                        <button
                            key={t.value}
                            role="tab"
                            aria-selected={filters.status === t.value}
                            onClick={() =>
                                router.get(
                                    route('recurring-invoices.index'),
                                    { status: t.value === 'all' ? undefined : t.value },
                                    { preserveState: true, replace: true },
                                )
                            }
                            className={cn(
                                'rounded-md px-3 py-1 text-sm font-medium transition-colors',
                                filters.status === t.value ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>

                {profiles.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <Repeat className="text-muted-foreground size-8" />
                        <p className="font-medium">No recurring profiles{filters.status !== 'all' ? ' with this status' : ' yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            Set up the items and a schedule once; KhataFlow creates each invoice on the day it is due.
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-2 font-medium">Profile</th>
                                    <th className="px-4 py-2 font-medium">Customer</th>
                                    <th className="px-4 py-2 font-medium">Frequency</th>
                                    <th className="px-4 py-2 font-medium">Next invoice</th>
                                    <th className="px-4 py-2 font-medium">Last invoice</th>
                                    <th className="px-4 py-2 font-medium">Status</th>
                                    <th className="px-4 py-2 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {profiles.data.map((p) => (
                                    <tr key={p.id} className="hover:bg-muted/40">
                                        <td className="px-4 py-2">
                                            <Link href={route('recurring-invoices.show', p.id)} className="font-medium hover:underline">
                                                {p.profile_name}
                                            </Link>
                                            {p.has_error && (
                                                <AlertTriangle className="ml-2 inline size-4 text-amber-600" aria-label="Last run failed" />
                                            )}
                                            <div className="text-muted-foreground text-xs">
                                                {p.invoices_count} invoice{p.invoices_count === 1 ? '' : 's'} made
                                            </div>
                                        </td>
                                        <td className="px-4 py-2">{p.customer ?? '—'}</td>
                                        <td className="px-4 py-2">{p.frequency}</td>
                                        <td className="px-4 py-2">{p.next_run_date ? formatDate(p.next_run_date) : '—'}</td>
                                        <td className="px-4 py-2">{p.last_run_date ? formatDate(p.last_run_date) : '—'}</td>
                                        <td className="px-4 py-2">
                                            <InvoiceStatusBadge status={p.status} />
                                        </td>
                                        <td className="px-4 py-2 text-right tabular-nums">{formatMoney(p.total)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination page={profiles} noun="profiles" />
            </div>
        </AppLayout>
    );
}
