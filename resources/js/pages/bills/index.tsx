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
import { FileText, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface BillRow {
    id: number;
    bill_number: string;
    reference: string | null;
    bill_date: string;
    due_date: string;
    vendor_name: string;
    total: string;
    balance_due: string;
    display_status: string;
}

type Status = 'all' | 'unpaid' | 'overdue' | 'paid';

interface Props {
    bills: Paginated<BillRow>;
    filters: { search: string; status: Status };
    summary: { outstanding: string; overdue: string; dueThisWeek: string };
}

const TABS: { value: Status; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'paid', label: 'Paid' },
];

export default function BillsIndex({ bills, filters, summary }: Props) {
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
            route('bills.index'),
            { search: q.search || undefined, status: q.status === 'all' ? undefined : q.status },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasFilters = filters.search !== '' || filters.status !== 'all';

    return (
        <AppLayout breadcrumbs={[{ title: 'Bills', href: route('bills.index') }]}>
            <Head title="Bills" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading title="Bills" description="Invoices your vendors have sent you: what you owe." />
                    {can('bills.create') && (
                        <Button asChild className="shrink-0">
                            <Link href={route('bills.create')}>
                                <Plus className="size-4" /> Record bill
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    <SummaryTile label="You owe" value={formatMoney(summary.outstanding)} />
                    <SummaryTile label="Overdue" value={formatMoney(summary.overdue)} tone={Number(summary.overdue) > 0 ? 'danger' : undefined} />
                    <SummaryTile label="Due in the next 7 days" value={formatMoney(summary.dueThisWeek)} />
                </div>

                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-wrap gap-1 rounded-lg border p-1" role="tablist" aria-label="Bill status">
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
                            placeholder="Search bill number, reference or vendor"
                            className="pl-9"
                            aria-label="Search bills"
                        />
                    </div>
                </div>

                {bills.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <FileText className="text-muted-foreground size-8" />
                        <p className="font-medium">{hasFilters ? 'No bills match' : 'No bills yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {hasFilters
                                ? 'Try a different search or status.'
                                : 'Record a vendor’s invoice to track what you owe and the GST you can claim.'}
                        </p>
                        {!hasFilters && can('bills.create') && (
                            <Button asChild size="sm" className="mt-2">
                                <Link href={route('bills.create')}>
                                    <Plus className="size-4" /> Record bill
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
                                    <th className="px-4 py-3 font-medium">Bill #</th>
                                    <th className="px-4 py-3 font-medium">Vendor</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="hidden px-4 py-3 font-medium md:table-cell">Due date</th>
                                    <th className="px-4 py-3 text-right font-medium">Amount</th>
                                    <th className="px-4 py-3 text-right font-medium">Balance due</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {bills.data.map((i) => (
                                    <tr
                                        key={i.id}
                                        className="hover:bg-muted/40 cursor-pointer"
                                        onClick={() => router.visit(route('bills.show', i.id))}
                                    >
                                        <td className="px-4 py-3">{formatDate(i.bill_date)}</td>
                                        <td className="px-4 py-3 font-medium">
                                            <Link href={route('bills.show', i.id)} className="hover:underline" onClick={(e) => e.stopPropagation()}>
                                                {i.bill_number}
                                            </Link>
                                            {i.reference && <div className="text-muted-foreground text-xs font-normal">{i.reference}</div>}
                                        </td>
                                        <td className="max-w-56 truncate px-4 py-3">{i.vendor_name}</td>
                                        <td className="px-4 py-3">
                                            <InvoiceStatusBadge status={i.display_status} />
                                        </td>
                                        <td className="hidden px-4 py-3 md:table-cell">{formatDate(i.due_date)}</td>
                                        <td className="px-4 py-3 text-right tabular-nums">{formatMoney(i.total)}</td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">{formatMoney(i.balance_due)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination page={bills} noun="bills" />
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
