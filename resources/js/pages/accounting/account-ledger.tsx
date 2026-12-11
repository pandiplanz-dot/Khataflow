import { type Period, PeriodFilter } from '@/components/report-filters';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { Head, Link } from '@inertiajs/react';

interface Row {
    id: number;
    date: string;
    narration: string | null;
    contact: string | null;
    source: { label: string; route: string; id: number | null };
    debit: string | null;
    credit: string | null;
    balance: string;
}

interface Props {
    account: {
        id: number;
        code: string | null;
        name: string;
        type_label: string;
        sub_type_label: string;
        description: string | null;
        debit_normal: boolean;
    };
    ledger: { opening: string; rows: Row[]; totals: { debit: string; credit: string }; closing: string };
    period: Period;
}

export default function AccountLedger({ account, ledger, period }: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Chart of accounts', href: route('accounts.index') },
                { title: account.name, href: route('accounts.show', account.id) },
            ]}
        >
            <Head title={account.name} />

            <div className="space-y-6 px-4 py-6">
                <div>
                    <h1 className="text-xl font-semibold tracking-tight">
                        {account.code && <span className="text-muted-foreground mr-2 font-mono text-base">{account.code}</span>}
                        {account.name}
                    </h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {account.type_label} · {account.sub_type_label} · balance shown as {account.debit_normal ? 'debit' : 'credit'}
                        {account.description && ` · ${account.description}`}
                    </p>
                </div>

                <PeriodFilter period={period} url={route('accounts.show', account.id)} />

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm whitespace-nowrap">
                        <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                            <tr>
                                <th className="px-4 py-2 font-medium">Date</th>
                                <th className="px-4 py-2 font-medium">Transaction</th>
                                <th className="px-4 py-2 font-medium">Details</th>
                                <th className="px-4 py-2 text-right font-medium">Debit</th>
                                <th className="px-4 py-2 text-right font-medium">Credit</th>
                                <th className="px-4 py-2 text-right font-medium">Balance</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            <tr className="bg-muted/20">
                                <td className="px-4 py-2">{formatDate(period.from)}</td>
                                <td className="px-4 py-2 font-medium" colSpan={4}>
                                    Opening balance
                                </td>
                                <td className="px-4 py-2 text-right font-medium tabular-nums">{formatMoney(ledger.opening)}</td>
                            </tr>
                            {ledger.rows.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="text-muted-foreground px-4 py-8 text-center">
                                        No transactions in this period.
                                    </td>
                                </tr>
                            )}
                            {ledger.rows.map((r) => (
                                <tr key={r.id}>
                                    <td className="px-4 py-2">{formatDate(r.date)}</td>
                                    <td className="px-4 py-2">
                                        <Link
                                            href={r.source.id ? route(r.source.route, r.source.id) : route(r.source.route)}
                                            className="hover:underline"
                                        >
                                            {r.source.label}
                                        </Link>
                                    </td>
                                    <td className="max-w-md truncate px-4 py-2">
                                        {r.narration}
                                        {r.contact && <span className="text-muted-foreground"> · {r.contact}</span>}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(r.debit)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(r.credit)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(r.balance)}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot className="border-t font-semibold">
                            <tr>
                                <td className="px-4 py-2" colSpan={3}>
                                    Closing balance · {formatDate(period.to)}
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">{formatMoney(ledger.totals.debit)}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{formatMoney(ledger.totals.credit)}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{formatMoney(ledger.closing)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
