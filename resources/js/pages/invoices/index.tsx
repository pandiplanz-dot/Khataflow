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

interface InvoiceRow {
    id: number;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    customer_name: string;
    total: string;
    balance_due: string;
    display_status: string;
}

type Status = 'all' | 'draft' | 'unpaid' | 'overdue' | 'paid' | 'void';

interface Props {
    invoices: Paginated<InvoiceRow>;
    filters: { search: string; status: Status };
    summary: { outstanding: string; overdue: string; drafts: number };
}

const TABS: { value: Status; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'draft', label: 'Draft' },
    { value: 'unpaid', label: 'Unpaid' },
    { value: 'overdue', label: 'Overdue' },
    { value: 'paid', label: 'Paid' },
    { value: 'void', label: 'Void' },
];

export default function InvoicesIndex({ invoices, filters, summary }: Props) {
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
            route('invoices.index'),
            { search: q.search || undefined, status: q.status === 'all' ? undefined : q.status },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasFilters = filters.search !== '' || filters.status !== 'all';

    return (
        <AppLayout breadcrumbs={[{ title: 'Invoices', href: route('invoices.index') }]}>
            <Head title="Invoices" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading title="Invoices" description="GST invoices you have issued to customers." />
                    {can('invoices.create') && (
                        <Button asChild className="shrink-0">
                            <Link href={route('invoices.create')}>
                                <Plus className="size-4" /> New invoice
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    <SummaryTile label="Outstanding" value={formatMoney(summary.outstanding)} />
                    <SummaryTile label="Overdue" value={formatMoney(summary.overdue)} tone={Number(summary.overdue) > 0 ? 'danger' : undefined} />
                    <SummaryTile label="Drafts" value={String(summary.drafts)} />
                </div>

                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-wrap gap-1 rounded-lg border p-1" role="tablist" aria-label="Invoice status">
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
                            placeholder="Search number or customer"
                            className="pl-9"
                            aria-label="Search invoices"
                        />
                    </div>
                </div>

                {invoices.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <FileText className="text-muted-foreground size-8" />
                        <p className="font-medium">{hasFilters ? 'No invoices match' : 'No invoices yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {hasFilters
                                ? 'Try a different search or status.'
                                : 'Create your first GST invoice. Tax is worked out from the customer’s state.'}
                        </p>
                        {!hasFilters && can('invoices.create') && (
                            <Button asChild size="sm" className="mt-2">
                                <Link href={route('invoices.create')}>
                                    <Plus className="size-4" /> New invoice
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
                                    <th className="px-4 py-3 font-medium">Invoice #</th>
                                    <th className="px-4 py-3 font-medium">Customer</th>
                                    <th className="px-4 py-3 font-medium">Status</th>
                                    <th className="hidden px-4 py-3 font-medium md:table-cell">Due date</th>
                                    <th className="px-4 py-3 text-right font-medium">Amount</th>
                                    <th className="px-4 py-3 text-right font-medium">Balance due</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {invoices.data.map((i) => (
                                    <tr
                                        key={i.id}
                                        className="hover:bg-muted/40 cursor-pointer"
                                        onClick={() => router.visit(route('invoices.show', i.id))}
                                    >
                                        <td className="px-4 py-3">{formatDate(i.invoice_date)}</td>
                                        <td className="px-4 py-3 font-medium">
                                            <Link
                                                href={route('invoices.show', i.id)}
                                                className="hover:underline"
                                                onClick={(e) => e.stopPropagation()}
                                            >
                                                {i.invoice_number}
                                            </Link>
                                        </td>
                                        <td className="max-w-56 truncate px-4 py-3">{i.customer_name}</td>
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

                <Pagination page={invoices} noun="invoices" />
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
