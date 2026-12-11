import { AsOfFilter } from '@/components/report-filters';
import { PrintButton } from '@/components/statement';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';

type Amounts = Record<string, string>;

interface Props {
    kind: 'receivables' | 'payables';
    report: {
        buckets: Record<string, string>;
        rows: (Amounts & { contact_id: number; name: string; count: number })[];
        totals: Amounts;
    };
    asOf: string;
}

export default function Ageing({ kind, report, asOf }: Props) {
    const receivables = kind === 'receivables';
    const title = receivables ? 'Receivables ageing' : 'Payables ageing';
    const buckets = Object.entries(report.buckets);
    // Older buckets get a stronger tint, so the overdue money stands out.
    const tone = (key: string) =>
        key === 'd45_plus' ? 'text-red-700 dark:text-red-400' : key === 'd31_45' ? 'text-amber-700 dark:text-amber-400' : '';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Reports', href: route('reports.index') },
                { title, href: route('reports.ageing', kind) },
            ]}
        >
            <Head title={title} />
            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                        <p className="text-muted-foreground text-sm">
                            {receivables ? 'What customers owe you' : 'What you owe vendors'}, by days past the due date · as of {formatDate(asOf)}
                        </p>
                    </div>
                    <PrintButton />
                </div>

                <AsOfFilter asOf={asOf} url={route('reports.ageing', kind)} />

                <div className="overflow-x-auto rounded-lg border">
                    <table className="w-full text-sm whitespace-nowrap">
                        <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                            <tr>
                                <th className="px-4 py-2 font-medium">{receivables ? 'Customer' : 'Vendor'}</th>
                                {buckets.map(([key, label]) => (
                                    <th key={key} className="px-4 py-2 text-right font-medium">
                                        {label}
                                    </th>
                                ))}
                                <th className="px-4 py-2 text-right font-medium">Total</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {report.rows.length === 0 && (
                                <tr>
                                    <td colSpan={buckets.length + 2} className="text-muted-foreground px-4 py-8 text-center">
                                        Nothing outstanding.
                                    </td>
                                </tr>
                            )}
                            {report.rows.map((r) => (
                                <tr key={r.contact_id}>
                                    <td className="px-4 py-2">
                                        <Link
                                            href={route(receivables ? 'invoices.index' : 'bills.index', { status: 'unpaid', search: r.name })}
                                            className="font-medium hover:underline"
                                        >
                                            {r.name}
                                        </Link>
                                        <span className="text-muted-foreground ml-2 text-xs">
                                            {r.count} {receivables ? 'invoice' : 'bill'}
                                            {r.count === 1 ? '' : 's'}
                                        </span>
                                    </td>
                                    {buckets.map(([key]) => (
                                        <td key={key} className={cn('px-4 py-2 text-right tabular-nums', Number(r[key]) > 0 && tone(key))}>
                                            {Number(r[key]) === 0 ? '—' : formatMoney(r[key])}
                                        </td>
                                    ))}
                                    <td className="px-4 py-2 text-right font-medium tabular-nums">{formatMoney(r.total)}</td>
                                </tr>
                            ))}
                        </tbody>
                        {report.rows.length > 0 && (
                            <tfoot className="border-t-2 font-semibold">
                                <tr>
                                    <td className="px-4 py-2">Total</td>
                                    {buckets.map(([key]) => (
                                        <td key={key} className="px-4 py-2 text-right tabular-nums">
                                            {formatMoney(report.totals[key])}
                                        </td>
                                    ))}
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(report.totals.total)}</td>
                                </tr>
                            </tfoot>
                        )}
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
