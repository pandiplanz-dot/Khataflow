import Heading from '@/components/heading';
import { NativeSelect } from '@/components/native-select';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Paperclip, Pencil, Plus, Receipt, Search, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface ExpenseRow {
    id: number;
    expense_date: string;
    category: string | null;
    vendor: string | null;
    mode: string | null;
    reference: string | null;
    tax: string;
    total: string;
    has_receipt: boolean;
}

interface Props {
    expenses: Paginated<ExpenseRow>;
    categories: { id: number; name: string }[];
    filters: { search: string; category: number | null };
    summary: { thisMonth: string; gstThisMonth: string; filteredTotal: string };
}

export default function ExpensesIndex({ expenses, categories, filters, summary }: Props) {
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const [deleting, setDeleting] = useState<ExpenseRow | null>(null);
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
            route('expenses.index'),
            { search: q.search || undefined, category: q.category || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasFilters = filters.search !== '' || filters.category !== null;

    return (
        <AppLayout breadcrumbs={[{ title: 'Expenses', href: route('expenses.index') }]}>
            <Head title="Expenses" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading title="Expenses" description="Costs paid directly: rent, fuel, travel. GST on them is tracked for input credit." />
                    {can('expenses.create') && (
                        <Button asChild className="shrink-0">
                            <Link href={route('expenses.create')}>
                                <Plus className="size-4" /> Record expense
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    <Tile label="Spent this month" value={formatMoney(summary.thisMonth)} />
                    <Tile label="GST paid this month" value={formatMoney(summary.gstThisMonth)} />
                    <Tile label={hasFilters ? 'Total of filtered expenses' : 'Total of all expenses'} value={formatMoney(summary.filteredTotal)} />
                </div>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <NativeSelect
                        aria-label="Filter by category"
                        value={filters.category ?? ''}
                        onChange={(e) => applyFilters({ category: e.target.value ? Number(e.target.value) : null })}
                        className="sm:w-64"
                    >
                        <option value="">All categories</option>
                        {categories.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </NativeSelect>
                    <div className="relative sm:w-80">
                        <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search vendor, reference or notes"
                            className="pl-9"
                            aria-label="Search expenses"
                        />
                    </div>
                </div>

                {expenses.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <Receipt className="text-muted-foreground size-8" />
                        <p className="font-medium">{hasFilters ? 'No expenses match' : 'No expenses yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {hasFilters
                                ? 'Try a different search or category.'
                                : 'Record what you spend and attach the receipt, so nothing is missed at tax time.'}
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Date</th>
                                    <th className="px-4 py-3 font-medium">Category</th>
                                    <th className="px-4 py-3 font-medium">Vendor</th>
                                    <th className="hidden px-4 py-3 font-medium md:table-cell">Paid via</th>
                                    <th className="px-4 py-3 text-right font-medium">GST</th>
                                    <th className="px-4 py-3 text-right font-medium">Amount</th>
                                    <th className="px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {expenses.data.map((e) => (
                                    <tr key={e.id}>
                                        <td className="px-4 py-3">{formatDate(e.expense_date)}</td>
                                        <td className="px-4 py-3 font-medium">
                                            {e.category}
                                            {e.reference && <div className="text-muted-foreground text-xs font-normal">{e.reference}</div>}
                                        </td>
                                        <td className="max-w-48 truncate px-4 py-3">{e.vendor ?? '—'}</td>
                                        <td className="hidden px-4 py-3 md:table-cell">{e.mode ?? '—'}</td>
                                        <td className="text-muted-foreground px-4 py-3 text-right tabular-nums">
                                            {Number(e.tax) > 0 ? formatMoney(e.tax) : '—'}
                                        </td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">{formatMoney(e.total)}</td>
                                        <td className="px-4 py-3">
                                            <div className="flex justify-end gap-1">
                                                {e.has_receipt && (
                                                    <Button variant="ghost" size="icon" asChild aria-label="View receipt">
                                                        <a href={route('expenses.receipt', e.id)} target="_blank" rel="noreferrer">
                                                            <Paperclip className="size-4" />
                                                        </a>
                                                    </Button>
                                                )}
                                                {can('expenses.edit') && (
                                                    <Button variant="ghost" size="icon" asChild aria-label="Edit expense">
                                                        <Link href={route('expenses.edit', e.id)}>
                                                            <Pencil className="size-4" />
                                                        </Link>
                                                    </Button>
                                                )}
                                                {can('expenses.delete') && (
                                                    <Button variant="ghost" size="icon" aria-label="Delete expense" onClick={() => setDeleting(e)}>
                                                        <Trash2 className="size-4 text-red-600" />
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination page={expenses} noun="expenses" />
            </div>

            <Dialog open={deleting !== null} onOpenChange={(o) => !o && setDeleting(null)}>
                <DialogContent>
                    <DialogTitle>Delete this expense?</DialogTitle>
                    <DialogDescription>
                        {deleting && `${deleting.category}, ${formatMoney(deleting.total)} on ${formatDate(deleting.expense_date)}.`} The expense and
                        its receipt are removed permanently.
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={() =>
                                deleting &&
                                router.delete(route('expenses.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) })
                            }
                        >
                            Delete expense
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function Tile({ label, value }: { label: string; value: string }) {
    return (
        <div className="rounded-lg border px-4 py-3">
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className="mt-1 text-lg font-semibold tabular-nums">{value}</div>
        </div>
    );
}
