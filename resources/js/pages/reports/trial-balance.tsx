import { AsOfFilter } from '@/components/report-filters';
import { PrintButton } from '@/components/statement';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, TriangleAlert } from 'lucide-react';

interface Props {
    report: {
        rows: { id: number; code: string | null; name: string; type: string; debit: string | null; credit: string | null }[];
        totals: { debit: string; credit: string };
        balanced: boolean;
    };
    asOf: string;
}

export default function TrialBalance({ report, asOf }: Props) {
    const { auth } = usePage<SharedData>().props;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Reports', href: route('reports.index') },
                { title: 'Trial Balance', href: route('reports.trial-balance') },
            ]}
        >
            <Head title="Trial Balance" />
            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">Trial Balance</h1>
                        <p className="text-muted-foreground text-sm">
                            {auth.company?.name} · as of {formatDate(asOf)}
                        </p>
                    </div>
                    <PrintButton />
                </div>

                <AsOfFilter asOf={asOf} url={route('reports.trial-balance')} />

                <p
                    className={`flex items-center gap-2 text-sm ${report.balanced ? 'text-green-700 dark:text-green-400' : 'text-red-700 dark:text-red-400'}`}
                >
                    {report.balanced ? <CircleCheck className="size-4" /> : <TriangleAlert className="size-4" />}
                    {report.balanced ? 'Debits equal credits.' : 'Debits and credits do not match.'}
                </p>

                <div className="max-w-3xl overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm whitespace-nowrap">
                        <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                            <tr>
                                <th className="w-24 px-4 py-2 font-medium">Code</th>
                                <th className="px-4 py-2 font-medium">Account</th>
                                <th className="px-4 py-2 text-right font-medium">Debit</th>
                                <th className="px-4 py-2 text-right font-medium">Credit</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {report.rows.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="text-muted-foreground px-4 py-8 text-center">
                                        No transactions up to this date.
                                    </td>
                                </tr>
                            )}
                            {report.rows.map((r) => (
                                <tr key={r.id}>
                                    <td className="px-4 py-2 font-mono text-xs">{r.code ?? '—'}</td>
                                    <td className="px-4 py-2">
                                        <Link href={route('accounts.show', r.id)} className="hover:underline">
                                            {r.name}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(r.debit)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(r.credit)}</td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot className="border-t-2 font-semibold">
                            <tr>
                                <td className="px-4 py-2" colSpan={2}>
                                    Total
                                </td>
                                <td className="px-4 py-2 text-right tabular-nums">{formatMoney(report.totals.debit)}</td>
                                <td className="px-4 py-2 text-right tabular-nums">{formatMoney(report.totals.credit)}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
