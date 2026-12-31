import Heading from '@/components/heading';
import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ClipboardList, FileSpreadsheet, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface EstimateRow {
    id: number;
    estimate_number: string;
    reference: string | null;
    estimate_date: string;
    expiry_date: string;
    customer_name: string;
    total: string;
    display_status: string;
}

type Status = 'all' | 'draft' | 'sent' | 'accepted' | 'declined' | 'invoiced';

interface Props {
    estimates: Paginated<EstimateRow>;
    filters: { search: string; status: Status };
    summary: { open: string; accepted: string; invoicedThisMonth: number };
}

const TABS: { value: Status; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'draft', label: 'Draft' },
    { value: 'sent', label: 'Sent' },
    { value: 'accepted', label: 'Accepted' },
    { value: 'declined', label: 'Declined' },
    { value: 'invoiced', label: 'Invoiced' },
];

export default function EstimatesIndex({ estimates, filters, summary }: Props) {
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const timer = setTimeout(() => applyFilters({ search }), 300);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const applyFilters = (changes: Partial<Props['filters']>) => {
        const q = { ...filters, ...changes };
        router.get(
            route('estimates.index'),
            { search: q.search || undefined, status: q.status === 'all' ? undefined : q.status },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasFilters = filters.search !== '' || filters.status !== 'all';

    return (
        <AppLayout breadcrumbs={[{ title: 'Estimates', href: route('estimates.index') }]}>
            <Head title="Estimates" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex flex-col items-start justify-between gap-4 sm:flex-row">
                    <Heading title="Estimates" description="Quotes for customers. Convert accepted ones into invoices." />
                    {can('estimates.create') && (
                        <div className="flex shrink-0 flex-wrap gap-2">
                            <Button asChild variant="outline">
                                <Link href={route('estimates.import.create')}>
                                    <FileSpreadsheet className="size-4" /> Import Excel
                                </Link>
                            </Button>
                            <Button asChild>
                                <Link href={route('estimates.create')}>
                                    <Plus className="size-4" /> New estimate
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    <SummaryTile label="Awaiting response (draft + sent)" value={formatMoney(summary.open)} />
                    <SummaryTile label="Accepted, not yet invoiced" value={formatMoney(summary.accepted)} />
                    <SummaryTile label="Invoiced this month" value={String(summary.invoicedThisMonth)} />
                </div>

                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-wrap gap-1 rounded-lg border p-1" role="tablist" aria-label="Estimate status">
                        {TABS.map((t) => (
                            <button
                                key={t.value}
                                role="tab"
                                aria-selected={filters.status === t.value}
                                onClick={() => applyFilters({ status: t.value })}
                                className={cn(
                                    'rounded-md px-3 py-1 text-sm font-medium transition-colors',
                                    filters.status === t.value ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t.label}
                            </button>
                        ))}
                    </div>
                    <div className="relative lg:w-80">
                        <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search number, reference or customer"
                            className="pl-9"
                            aria-label="Search estimates"
                        />
                    </div>
                </div>

                {estimates.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <ClipboardList className="text-muted-foreground size-8" />
                        <p className="font-medium">{hasFilters ? 'No estimates match' : 'No estimates yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {hasFilters
                                ? 'Try a different search or status.'
                                : 'Send a quote first; when the customer agrees, turn it into an invoice in one click.'}
                        </p>
                        {!hasFilters && can('estimates.create') && (
                            <Button asChild size="sm" className="mt-2">
                                <Link href={route('estimates.create')}>
                                    <Plus className="size-4" /> New estimate
                                </Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Date</th>
                                    <th className="px-4 py-3 font-medium">Estimate #</th>
                                    <th className="px-4 py-3 font-medium">Customer</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="hidden px-4 py-3 font-medium md:table-cell">Reference</th>
                                    <th className="hidden px-4 py-3 font-medium md:table-cell">Valid until</th>
                                    <th className="px-4 py-3 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {estimates.data.map((i) => (
                                    <tr
                                        key={i.id}
                                        className="hover:bg-muted/40 cursor-pointer"
                                        onClick={() => router.visit(route('estimates.show', i.id))}
                                    >
                                        <td className="px-4 py-3">{formatDate(i.estimate_date)}</td>
                                        <td className="px-4 py-3 font-medium">
                                            <Link
                                                href={route('estimates.show', i.id)}
                                                className="hover:underline"
                                                onClick={(e) => e.stopPropagation()}
                                            >
                                                {i.estimate_number}
                                            </Link>
                                        </td>
                                        <td className="max-w-56 truncate px-4 py-3">{i.customer_name}</td>
                                        <td className="px-4 py-3">
                                            <InvoiceStatusBadge status={i.display_status} />
                                        </td>
                                        <td className="hidden px-4 py-3 md:table-cell">{i.reference ?? '—'}</td>
                                        <td className="hidden px-4 py-3 md:table-cell">{formatDate(i.expiry_date)}</td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">{formatMoney(i.total)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination page={estimates} noun="estimates" />
            </div>
        </AppLayout>
    );
}

function SummaryTile({ label, value, tone }: { label: string; value: string; tone?: 'danger' }) {
    return (
        <div className="rounded-lg border px-4 py-3">
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className={cn('mt-1 text-lg font-semibold tabular-nums', tone === 'danger' && 'text-red-600 dark:text-red-400')}>{value}</div>
        </div>
    );
}
