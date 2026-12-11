import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { NotebookPen, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface JournalRow {
    id: number;
    journal_number: string;
    entry_date: string;
    reference: string | null;
    narration: string | null;
    amount: string;
}

export default function JournalsIndex({ journals, filters }: { journals: Paginated<JournalRow>; filters: { search: string } }) {
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const timer = setTimeout(
            () => router.get(route('journals.index'), { search: search || undefined }, { preserveState: true, preserveScroll: true, replace: true }),
            300,
        );
        return () => clearTimeout(timer);
    }, [search]);

    return (
        <AppLayout breadcrumbs={[{ title: 'Manual journals', href: route('journals.index') }]}>
            <Head title="Manual journals" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Manual journals"
                        description="Adjustments no document covers: capital introduced, loans, depreciation, corrections."
                    />
                    {can('journals.create') && (
                        <Button asChild className="shrink-0">
                            <Link href={route('journals.create')}>
                                <Plus className="size-4" /> New journal
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="relative lg:w-80">
                    <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search number, reference or notes"
                        className="pl-9"
                        aria-label="Search journals"
                    />
                </div>

                {journals.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <NotebookPen className="text-muted-foreground size-8" />
                        <p className="font-medium">{filters.search ? 'No journals match' : 'No manual journals yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {filters.search
                                ? 'Try a different search.'
                                : 'Invoices, bills, payments and expenses post themselves. Use a journal for anything else.'}
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Date</th>
                                    <th className="px-4 py-3 font-medium">Journal #</th>
                                    <th className="hidden px-4 py-3 font-medium md:table-cell">Reference</th>
                                    <th className="px-4 py-3 font-medium">Notes</th>
                                    <th className="px-4 py-3 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {journals.data.map((j) => (
                                    <tr
                                        key={j.id}
                                        className="hover:bg-muted/40 cursor-pointer"
                                        onClick={() => router.visit(route('journals.show', j.id))}
                                    >
                                        <td className="px-4 py-3">{formatDate(j.entry_date)}</td>
                                        <td className="px-4 py-3 font-medium">
                                            <Link
                                                href={route('journals.show', j.id)}
                                                className="hover:underline"
                                                onClick={(e) => e.stopPropagation()}
                                            >
                                                {j.journal_number}
                                            </Link>
                                        </td>
                                        <td className="hidden px-4 py-3 md:table-cell">{j.reference ?? '—'}</td>
                                        <td className="max-w-md truncate px-4 py-3">{j.narration}</td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">{formatMoney(j.amount)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination page={journals} noun="journals" />
            </div>
        </AppLayout>
    );
}
