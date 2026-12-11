import { type Period, PeriodFilter } from '@/components/report-filters';
import { PrintButton } from '@/components/statement';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney, formatPercent } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Head, Link } from '@inertiajs/react';
import { Download, Info } from 'lucide-react';
import { useState } from 'react';

type Row = Record<string, string | number | boolean | null>;

interface Props {
    gstr1: {
        b2b: Row[];
        b2cl: Row[];
        b2cs: Row[];
        exports: Row[];
        creditNotes: Row[];
        hsn: Row[];
        nilExempt: { nil_rated: string; exempt: string; non_gst: string };
        totals: { taxable: string; igst: string; cgst: string; sgst: string; value: string; count: number };
    };
    gstr3b: {
        outward: { label: string; taxable: string; igst: string; cgst: string; sgst: string }[];
        tax: { head: string; output: string; itc_bills: string; itc_expenses: string; itc: string; payable: string; carry_forward: string }[];
        totalPayable: string;
    };
    period: Period;
    gstin: string | null;
    b2clLimit: number;
}

/** Column definitions: [key, label, kind]. */
type Col = [string, string, ('money' | 'date' | 'text' | 'rate' | 'invoice')?];

const TAX_COLS: Col[] = [
    ['taxable', 'Taxable value', 'money'],
    ['igst', 'IGST', 'money'],
    ['cgst', 'CGST', 'money'],
    ['sgst', 'SGST', 'money'],
];

const INVOICE_COLS: Col[] = [
    ['gstin', 'GSTIN'],
    ['name', 'Customer'],
    ['number', 'Invoice #', 'invoice'],
    ['date', 'Date', 'date'],
    ['place_of_supply', 'Place of supply'],
    ['value', 'Invoice value', 'money'],
    ...TAX_COLS,
];

export default function GstReport({ gstr1, gstr3b, period, gstin, b2clLimit }: Props) {
    const [tab, setTab] = useState<'gstr1' | 'gstr3b'>('gstr1');
    const totalTax = Number(gstr1.totals.igst) + Number(gstr1.totals.cgst) + Number(gstr1.totals.sgst);
    const exportUrl = (section: string) => route('reports.gst', { preset: 'custom', from: period.from, to: period.to, export: section });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Reports', href: route('reports.index') },
                { title: 'GST summary', href: route('reports.gst') },
            ]}
        >
            <Head title="GST summary" />
            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">GST summary</h1>
                        <p className="text-muted-foreground text-sm">
                            {gstin ? `GSTIN ${gstin}` : 'No GSTIN on your company'} · {formatDate(period.from)} to {formatDate(period.to)}
                        </p>
                    </div>
                    <PrintButton />
                </div>

                <PeriodFilter period={period} url={route('reports.gst')} />

                <p className="text-muted-foreground flex max-w-3xl items-start gap-2 text-sm">
                    <Info className="mt-0.5 size-4 shrink-0" />
                    Figures to help prepare GSTR-1 and GSTR-3B, from issued invoices, credit notes, bills and expenses. Check them before filing on
                    the GST portal: reverse charge, advances and amendments are not included.
                </p>

                <div className="flex gap-1 rounded-lg border p-1 print:hidden" role="tablist" aria-label="Return">
                    {(
                        [
                            ['gstr1', 'GSTR-1 (sales)'],
                            ['gstr3b', 'GSTR-3B (tax summary)'],
                        ] as const
                    ).map(([value, label]) => (
                        <button
                            key={value}
                            role="tab"
                            aria-selected={tab === value}
                            onClick={() => setTab(value)}
                            className={cn(
                                'rounded-md px-3 py-1 text-sm font-medium transition-colors',
                                tab === value ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {tab === 'gstr1' ? (
                    <div className="space-y-8">
                        <div className="grid gap-3 sm:grid-cols-4">
                            <Tile label="Invoices issued" value={String(gstr1.totals.count)} />
                            <Tile label="Taxable value" value={formatMoney(gstr1.totals.taxable)} />
                            <Tile label="Tax charged" value={formatMoney(totalTax)} />
                            <Tile label="Invoice value" value={formatMoney(gstr1.totals.value)} />
                        </div>

                        <Section
                            title="B2B invoices"
                            hint="Customers with a GSTIN."
                            rows={gstr1.b2b}
                            cols={INVOICE_COLS}
                            exportUrl={exportUrl('b2b')}
                        />
                        <Section
                            title="B2C large"
                            hint={`Inter-state invoices above ${formatMoney(b2clLimit)} to customers without a GSTIN.`}
                            rows={gstr1.b2cl}
                            cols={INVOICE_COLS.filter(([k]) => k !== 'gstin')}
                            exportUrl={exportUrl('b2cl')}
                        />
                        <Section
                            title="B2C small"
                            hint="All other sales to customers without a GSTIN, by place of supply and rate."
                            rows={gstr1.b2cs}
                            cols={[['place_of_supply', 'Place of supply'], ['type', 'Supply'], ['rate', 'Rate', 'rate'], ...TAX_COLS]}
                            exportUrl={exportUrl('b2cs')}
                        />
                        <Section
                            title="Exports and SEZ"
                            hint="Zero-rated supplies."
                            rows={gstr1.exports}
                            cols={INVOICE_COLS}
                            exportUrl={exportUrl('exports')}
                        />
                        <Section
                            title="Credit notes"
                            hint="Registered customers go in CDNR, others in CDNUR."
                            rows={gstr1.creditNotes}
                            cols={[
                                ['gstin', 'GSTIN'],
                                ['name', 'Customer'],
                                ['number', 'Credit note #'],
                                ['date', 'Date', 'date'],
                                ['invoice', 'Against invoice'],
                                ['value', 'Value', 'money'],
                                ...TAX_COLS,
                            ]}
                            exportUrl={exportUrl('creditNotes')}
                        />
                        <Section
                            title="HSN summary"
                            rows={gstr1.hsn}
                            cols={[
                                ['hsn', 'HSN/SAC'],
                                ['description', 'Description'],
                                ['uqc', 'UQC'],
                                ['quantity', 'Quantity'],
                                ...TAX_COLS,
                                ['total', 'Total value', 'money'],
                            ]}
                            exportUrl={exportUrl('hsn')}
                        />

                        <div className="max-w-xl space-y-2">
                            <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Nil rated, exempt and non-GST</h2>
                            <div className="divide-y rounded-lg border text-sm">
                                {(
                                    [
                                        ['Nil rated', gstr1.nilExempt.nil_rated],
                                        ['Exempt', gstr1.nilExempt.exempt],
                                        ['Non-GST', gstr1.nilExempt.non_gst],
                                    ] as const
                                ).map(([label, value]) => (
                                    <div key={label} className="flex justify-between px-4 py-2">
                                        <span>{label}</span>
                                        <span className="tabular-nums">{formatMoney(value)}</span>
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                ) : (
                    <div className="space-y-8">
                        <div className="space-y-2">
                            <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">
                                3.1 Outward supplies (net of credit notes)
                            </h2>
                            <SimpleTable rows={gstr3b.outward} cols={[['label', 'Nature of supply'], ...TAX_COLS]} />
                        </div>

                        <div className="space-y-2">
                            <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">
                                Tax payable after input tax credit
                            </h2>
                            <SimpleTable
                                rows={gstr3b.tax}
                                cols={[
                                    ['head', 'Tax'],
                                    ['output', 'Output tax', 'money'],
                                    ['itc_bills', 'ITC: bills', 'money'],
                                    ['itc_expenses', 'ITC: expenses', 'money'],
                                    ['itc', 'Total ITC', 'money'],
                                    ['payable', 'Payable', 'money'],
                                    ['carry_forward', 'Credit left', 'money'],
                                ]}
                            />
                            <p className="text-muted-foreground text-sm">
                                Each tax is netted on its own. On the portal, IGST credit is used first and leftover credit can be set off across
                                heads, so the cash payable may be lower.
                            </p>
                        </div>

                        <div className="flex max-w-xs items-center justify-between rounded-lg border px-4 py-3">
                            <span className="text-sm font-medium">Total tax payable</span>
                            <span className="text-lg font-semibold tabular-nums">{formatMoney(gstr3b.totalPayable)}</span>
                        </div>
                    </div>
                )}
            </div>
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

function Section({ title, hint, rows, cols, exportUrl }: { title: string; hint?: string; rows: Row[]; cols: Col[]; exportUrl: string }) {
    return (
        <section className="space-y-2">
            <div className="flex items-end justify-between gap-4">
                <div>
                    <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">
                        {title} <span className="font-normal normal-case">· {rows.length}</span>
                    </h2>
                    {hint && <p className="text-muted-foreground text-xs">{hint}</p>}
                </div>
                {rows.length > 0 && (
                    <Button variant="outline" size="sm" asChild className="print:hidden">
                        <a href={exportUrl}>
                            <Download className="size-4" /> CSV
                        </a>
                    </Button>
                )}
            </div>
            {rows.length === 0 ? (
                <p className="text-muted-foreground rounded-lg border border-dashed px-4 py-4 text-sm">None in this period.</p>
            ) : (
                <SimpleTable rows={rows} cols={cols} />
            )}
        </section>
    );
}

function SimpleTable({ rows, cols }: { rows: Row[]; cols: Col[] }) {
    const isNumeric = (kind?: string) => kind === 'money' || kind === 'rate';

    return (
        <div className="overflow-x-auto rounded-lg border">
            <table className="w-full text-sm whitespace-nowrap">
                <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                    <tr>
                        {cols.map(([key, label, kind]) => (
                            <th key={key} className={cn('px-3 py-2 font-medium', isNumeric(kind) && 'text-right')}>
                                {label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y">
                    {rows.map((row, i) => (
                        <tr key={i}>
                            {cols.map(([key, , kind]) => {
                                const value = row[key];
                                return (
                                    <td
                                        key={key}
                                        className={cn(
                                            'px-3 py-2',
                                            isNumeric(kind) && 'text-right tabular-nums',
                                            key === 'label' && 'whitespace-normal',
                                        )}
                                    >
                                        {kind === 'money' ? (
                                            formatMoney(value as string)
                                        ) : kind === 'date' ? (
                                            formatDate(value as string)
                                        ) : kind === 'rate' ? (
                                            formatPercent(value as string)
                                        ) : kind === 'invoice' && row.id ? (
                                            <Link href={route('invoices.show', row.id as number)} className="hover:underline">
                                                {value}
                                            </Link>
                                        ) : (
                                            (value ?? '—')
                                        )}
                                    </td>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
