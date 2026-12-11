import Heading from '@/components/heading';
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
import { IndianRupee, Plus, Search, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface PaymentRow {
    id: number;
    payment_number: string;
    payment_date: string;
    vendor: string | null;
    mode: string | null;
    reference: string | null;
    amount: string;
    bills: { id: number; number: string | null }[];
}

interface Props {
    payments: Paginated<PaymentRow>;
    filters: { search: string };
}

export default function VendorPaymentsIndex({ payments, filters }: Props) {
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const [deleting, setDeleting] = useState<PaymentRow | null>(null);
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const timer = setTimeout(
            () =>
                router.get(
                    route('vendor-payments.index'),
                    { search: search || undefined },
                    { preserveState: true, preserveScroll: true, replace: true },
                ),
            300,
        );
        return () => clearTimeout(timer);
    }, [search]);

    const confirmDelete = () => {
        if (!deleting) return;
        router.delete(route('vendor-payments.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Payments made', href: route('vendor-payments.index') }]}>
            <Head title="Payments made" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading title="Payments made" description="Money you have paid vendors against their bills." />
                    {can('payments.create') && (
                        <Button asChild className="shrink-0">
                            <Link href={route('vendor-payments.create')}>
                                <Plus className="size-4" /> Record payment
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="relative sm:max-w-sm">
                    <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search number, vendor or reference"
                        className="pl-9"
                        aria-label="Search payments"
                    />
                </div>

                {payments.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <IndianRupee className="text-muted-foreground size-8" />
                        <p className="font-medium">{filters.search ? 'No payments match your search' : 'No payments yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {filters.search
                                ? 'Try a different search.'
                                : 'Record what you pay vendors, and their bills are marked paid automatically.'}
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Date</th>
                                    <th className="px-4 py-3 font-medium">Payment #</th>
                                    <th className="px-4 py-3 font-medium">Vendor</th>
                                    <th className="px-4 py-3 font-medium">Bills</th>
                                    <th className="hidden px-4 py-3 font-medium md:table-cell">Mode</th>
                                    <th className="hidden px-4 py-3 font-medium lg:table-cell">Reference</th>
                                    <th className="px-4 py-3 text-right font-medium">Amount</th>
                                    <th className="w-12" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {payments.data.map((p) => (
                                    <tr key={p.id}>
                                        <td className="px-4 py-3">{formatDate(p.payment_date)}</td>
                                        <td className="px-4 py-3 font-medium">{p.payment_number}</td>
                                        <td className="px-4 py-3">{p.vendor}</td>
                                        <td className="px-4 py-3">
                                            {p.bills.map((i, idx) => (
                                                <span key={i.id}>
                                                    {idx > 0 && ', '}
                                                    <Link href={route('bills.show', i.id)} className="hover:underline">
                                                        {i.number}
                                                    </Link>
                                                </span>
                                            ))}
                                        </td>
                                        <td className="hidden px-4 py-3 md:table-cell">{p.mode ?? '—'}</td>
                                        <td className="hidden px-4 py-3 lg:table-cell">{p.reference ?? '—'}</td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">{formatMoney(p.amount)}</td>
                                        <td className="px-2 py-3">
                                            {can('payments.delete') && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Delete ${p.payment_number}`}
                                                    onClick={() => setDeleting(p)}
                                                >
                                                    <Trash2 className="size-4 text-red-600" />
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination page={payments} noun="payments" />
            </div>

            <Dialog open={deleting !== null} onOpenChange={(o) => !o && setDeleting(null)}>
                <DialogContent>
                    <DialogTitle>Delete payment {deleting?.payment_number}?</DialogTitle>
                    <DialogDescription>
                        {deleting && `${formatMoney(deleting.amount)} will be removed and the bills it paid will show as unpaid again. `}This cannot
                        be undone.
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button variant="destructive" onClick={confirmDelete}>
                            Delete payment
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
