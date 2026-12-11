import Heading from '@/components/heading';
import { Pagination } from '@/components/pagination';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { FileMinus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface CreditNoteRow {
    id: number;
    credit_note_number: string;
    credit_note_date: string;
    customer_name: string;
    invoice: { id: number; number: string | null };
    reason: string;
    total: string;
}

interface Props {
    creditNotes: Paginated<CreditNoteRow>;
    filters: { search: string };
}

export default function CreditNotesIndex({ creditNotes, filters }: Props) {
    const [search, setSearch] = useState(filters.search);
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const timer = setTimeout(
            () =>
                router.get(
                    route('credit-notes.index'),
                    { search: search || undefined },
                    { preserveState: true, preserveScroll: true, replace: true },
                ),
            300,
        );
        return () => clearTimeout(timer);
    }, [search]);

    return (
        <AppLayout breadcrumbs={[{ title: 'Credit notes', href: route('credit-notes.index') }]}>
            <Head title="Credit notes" />

            <div className="space-y-6 px-4 py-6">
                <Heading
                    title="Credit notes"
                    description="Returns, discounts after the sale and corrections. To issue one, open the invoice and choose “Create credit note”."
                />

                <div className="relative lg:w-80">
                    <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                    <Input
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search number, customer or invoice"
                        className="pl-9"
                        aria-label="Search credit notes"
                    />
                </div>

                {creditNotes.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <FileMinus className="text-muted-foreground size-8" />
                        <p className="font-medium">{filters.search ? 'No credit notes match' : 'No credit notes yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {filters.search
                                ? 'Try a different search.'
                                : 'When a customer returns goods or you give a discount after invoicing, issue a credit note from that invoice.'}
                        </p>
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm whitespace-nowrap">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Date</th>
                                    <th className="px-4 py-3 font-medium">Credit note #</th>
                                    <th className="px-4 py-3 font-medium">Customer</th>
                                    <th className="px-4 py-3 font-medium">Invoice</th>
                                    <th className="hidden px-4 py-3 font-medium md:table-cell">Reason</th>
                                    <th className="px-4 py-3 text-right font-medium">Amount</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {creditNotes.data.map((n) => (
                                    <tr
                                        key={n.id}
                                        className="hover:bg-muted/40 cursor-pointer"
                                        onClick={() => router.visit(route('credit-notes.show', n.id))}
                                    >
                                        <td className="px-4 py-3">{formatDate(n.credit_note_date)}</td>
                                        <td className="px-4 py-3 font-medium">
                                            <Link
                                                href={route('credit-notes.show', n.id)}
                                                className="hover:underline"
                                                onClick={(e) => e.stopPropagation()}
                                            >
                                                {n.credit_note_number}
                                            </Link>
                                        </td>
                                        <td className="max-w-56 truncate px-4 py-3">{n.customer_name}</td>
                                        <td className="px-4 py-3">{n.invoice.number}</td>
                                        <td className="hidden px-4 py-3 md:table-cell">{n.reason}</td>
                                        <td className="px-4 py-3 text-right font-medium tabular-nums">{formatMoney(n.total)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination page={creditNotes} noun="credit notes" />
            </div>
        </AppLayout>
    );
}
