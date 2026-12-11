import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Button } from '@/components/ui/button';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate, today } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { AlertTriangle, FileText, Plus } from 'lucide-react';
import { useState } from 'react';

interface Stats {
    receivables: string;
    overdue: string;
    overdueCount: number;
    salesThisMonth: string;
    collectedThisMonth: string;
    salesThisYear: string;
    financialYear: string;
    payables: string;
    payablesOverdue: string;
    spentThisMonth: string;
    monthly: { month: string; sales: number; collected: number }[];
    aging: { label: string; amount: number }[];
    topCustomers: { contact_id: number; name: string; balance: string; invoices: number }[];
    recentInvoices: {
        id: number;
        invoice_number: string;
        invoice_date: string;
        due_date: string;
        customer_name: string;
        total: string;
        balance_due: string;
        status: string;
    }[];
}

// Categorical slots 1 and 2 of the reference data-viz palette (validated light and dark steps).
const SERIES = {
    sales: { label: 'Invoiced', className: 'bg-[#257de0] dark:bg-[#338ced]' },
    collected: { label: 'Collected', className: 'bg-[#f47230] dark:bg-[#e76624]' },
} as const;

/** Compact rupees for axis ticks: ₹1.2L, ₹3.5Cr, ₹40K. */
function compact(n: number): string {
    if (n >= 1e7) return `₹${+(n / 1e7).toFixed(1)}Cr`;
    if (n >= 1e5) return `₹${+(n / 1e5).toFixed(1)}L`;
    if (n >= 1e3) return `₹${+(n / 1e3).toFixed(0)}K`;
    return `₹${Math.round(n)}`;
}

/** A round axis maximum at or above the largest value, split into 4 even steps. */
function niceMax(max: number): number {
    if (max <= 0) return 1000;
    const step = Math.pow(10, Math.floor(Math.log10(max / 4)));
    const unit = [1, 2, 2.5, 5, 10].map((m) => m * step).find((s) => s * 4 >= max) ?? step * 10;
    return unit * 4;
}

export default function Dashboard({ stats }: { stats: Stats | null }) {
    const { auth } = usePage<SharedData>().props;
    const can = useCan();

    return (
        <AppLayout breadcrumbs={[{ title: 'Dashboard', href: '/dashboard' }]}>
            <Head title="Dashboard" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">{auth.company?.name}</h1>
                        <p className="text-muted-foreground text-sm">
                            {stats
                                ? `Financial year ${stats.financialYear}. Figures update as you invoice and record payments.`
                                : 'Welcome to KhataFlow.'}
                        </p>
                    </div>
                    <div className="flex gap-2">
                        {can('payments.create') && (
                            <Button variant="outline" asChild>
                                <Link href={route('payments.create')}>Record payment</Link>
                            </Button>
                        )}
                        {can('invoices.create') && (
                            <Button asChild>
                                <Link href={route('invoices.create')}>
                                    <Plus className="size-4" /> New invoice
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {!stats ? (
                    <p className="text-muted-foreground rounded-lg border border-dashed p-8 text-center text-sm">
                        Your role does not include the dashboard. Use the menu to get to your work.
                    </p>
                ) : (
                    <>
                        <div className="grid gap-4 2xl:grid-cols-[minmax(0,1.2fr)_minmax(0,2fr)]">
                            <div className="flex flex-col justify-between rounded-xl border p-5">
                                <div className="text-muted-foreground text-sm">Total receivables</div>
                                <div className="mt-2 text-4xl font-semibold tracking-tight break-all sm:text-5xl">
                                    {formatMoney(stats.receivables)}
                                </div>
                                <div className="mt-3 text-sm">
                                    {Number(stats.overdue) > 0 ? (
                                        <Link
                                            href={route('invoices.index', { status: 'overdue' })}
                                            className="inline-flex items-center gap-1.5 text-red-700 hover:underline dark:text-red-400"
                                        >
                                            <AlertTriangle className="size-4" aria-hidden />
                                            Overdue: {formatMoney(stats.overdue)} across {stats.overdueCount}{' '}
                                            {stats.overdueCount === 1 ? 'invoice' : 'invoices'}
                                        </Link>
                                    ) : (
                                        <span className="text-muted-foreground">Nothing overdue.</span>
                                    )}
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <Tile label="Invoiced this month" value={formatMoney(stats.salesThisMonth)} />
                                <Tile label="Collected this month" value={formatMoney(stats.collectedThisMonth)} />
                                <Tile label={`Invoiced in FY ${stats.financialYear}`} value={formatMoney(stats.salesThisYear)} />
                                <Tile label="You owe vendors" value={formatMoney(stats.payables)} href={route('bills.index', { status: 'unpaid' })} />
                                <Tile
                                    label="Bills overdue"
                                    value={formatMoney(stats.payablesOverdue)}
                                    href={Number(stats.payablesOverdue) > 0 ? route('bills.index', { status: 'overdue' }) : undefined}
                                />
                                <Tile label="Spent this month" hint="Bills + expenses" value={formatMoney(stats.spentThisMonth)} />
                            </div>
                        </div>

                        <div className="grid gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                            <MonthlyChart data={stats.monthly} />
                            <AgingCard aging={stats.aging} total={Number(stats.receivables)} />
                        </div>

                        <div className="grid gap-4 xl:grid-cols-2">
                            <Card title="Customers who owe the most">
                                {stats.topCustomers.length === 0 ? (
                                    <Empty text="No outstanding balances." />
                                ) : (
                                    <table className="w-full text-sm">
                                        <tbody className="divide-y">
                                            {stats.topCustomers.map((c) => (
                                                <tr key={c.contact_id}>
                                                    <td className="py-2.5">
                                                        <div className="font-medium">{c.name}</div>
                                                        <div className="text-muted-foreground text-xs">
                                                            {c.invoices} unpaid {c.invoices === 1 ? 'invoice' : 'invoices'}
                                                        </div>
                                                    </td>
                                                    <td className="py-2.5 text-right font-medium tabular-nums">{formatMoney(c.balance)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </Card>
                            <Card
                                title="Recent invoices"
                                action={
                                    <Link href={route('invoices.index')} className="text-muted-foreground text-sm hover:underline">
                                        View all
                                    </Link>
                                }
                            >
                                {stats.recentInvoices.length === 0 ? (
                                    <Empty text="No invoices yet." icon />
                                ) : (
                                    <table className="w-full text-sm">
                                        <tbody className="divide-y">
                                            {stats.recentInvoices.map((i) => (
                                                <tr key={i.id}>
                                                    <td className="py-2.5">
                                                        <Link href={route('invoices.show', i.id)} className="font-medium hover:underline">
                                                            {i.invoice_number}
                                                        </Link>
                                                        <div className="text-muted-foreground text-xs">
                                                            {i.customer_name} · {formatDate(i.invoice_date)}
                                                        </div>
                                                    </td>
                                                    <td className="py-2.5">
                                                        <InvoiceStatusBadge
                                                            status={
                                                                ['sent', 'partially_paid'].includes(i.status) && i.due_date < today()
                                                                    ? 'overdue'
                                                                    : i.status
                                                            }
                                                        />
                                                    </td>
                                                    <td className="py-2.5 text-right tabular-nums">{formatMoney(i.total)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </Card>
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

function Tile({ label, value, hint, href }: { label: string; value: string; hint?: string; href?: string }) {
    const body = (
        <>
            <div className="text-muted-foreground text-sm">{label}</div>
            <div className="mt-2 text-xl font-semibold tracking-tight break-all xl:text-2xl">{value}</div>
            {hint && <div className="text-muted-foreground mt-1 text-xs">{hint}</div>}
        </>
    );

    return href ? (
        <Link href={href} className="hover:bg-muted/40 rounded-xl border p-5 transition-colors">
            {body}
        </Link>
    ) : (
        <div className="rounded-xl border p-5">{body}</div>
    );
}

function Card({ title, action, children }: { title: string; action?: React.ReactNode; children: React.ReactNode }) {
    return (
        <section className="rounded-xl border p-5">
            <div className="mb-3 flex items-center justify-between gap-2">
                <h2 className="font-semibold">{title}</h2>
                {action}
            </div>
            {children}
        </section>
    );
}

function Empty({ text, icon }: { text: string; icon?: boolean }) {
    return (
        <div className="text-muted-foreground flex flex-col items-center gap-2 py-8 text-center text-sm">
            {icon && <FileText className="size-6" />}
            {text}
        </div>
    );
}

/** Invoiced vs collected per month: grouped columns with a legend, hover/focus tooltip and a table view. */
function MonthlyChart({ data }: { data: Stats['monthly'] }) {
    const [hover, setHover] = useState<number | null>(null);
    const [asTable, setAsTable] = useState(false);
    const max = niceMax(Math.max(...data.flatMap((d) => [d.sales, d.collected])));
    const ticks = [4, 3, 2, 1, 0].map((i) => (max / 4) * i);
    const empty = data.every((d) => d.sales === 0 && d.collected === 0);

    return (
        <Card
            title="Invoiced vs collected"
            action={
                <button type="button" onClick={() => setAsTable(!asTable)} className="text-muted-foreground text-sm hover:underline">
                    {asTable ? 'Show chart' : 'Show table'}
                </button>
            }
        >
            <div className="text-muted-foreground mb-4 flex gap-4 text-xs">
                {Object.values(SERIES).map((s) => (
                    <span key={s.label} className="flex items-center gap-1.5">
                        <span className={cn('size-2.5 rounded-sm', s.className)} /> {s.label}
                    </span>
                ))}
                <span className="ml-auto">Last 6 months</span>
            </div>

            {asTable ? (
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left text-xs">
                        <tr>
                            <th className="py-1.5 font-medium">Month</th>
                            <th className="py-1.5 text-right font-medium">Invoiced</th>
                            <th className="py-1.5 text-right font-medium">Collected</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {data.map((d) => (
                            <tr key={d.month}>
                                <td className="py-1.5">{d.month}</td>
                                <td className="py-1.5 text-right tabular-nums">{formatMoney(d.sales)}</td>
                                <td className="py-1.5 text-right tabular-nums">{formatMoney(d.collected)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            ) : (
                <div className="flex gap-2">
                    <div className="text-muted-foreground flex h-56 flex-col justify-between pb-6 text-right text-[11px] tabular-nums" aria-hidden>
                        {ticks.map((t) => (
                            <span key={t} className="-translate-y-1/2 leading-none">
                                {compact(t)}
                            </span>
                        ))}
                    </div>
                    <div className="relative flex-1">
                        <div className="pointer-events-none absolute inset-x-0 top-0 bottom-6 flex flex-col justify-between" aria-hidden>
                            {ticks.map((t) => (
                                <div key={t} className="border-border/70 border-t" />
                            ))}
                        </div>
                        <div className="relative flex h-56 items-end">
                            {data.map((d, i) => (
                                <div
                                    key={d.month}
                                    className="relative flex h-full flex-1 flex-col justify-end outline-none"
                                    onMouseEnter={() => setHover(i)}
                                    onMouseLeave={() => setHover(null)}
                                    onFocus={() => setHover(i)}
                                    onBlur={() => setHover(null)}
                                    tabIndex={0}
                                    aria-label={`${d.month}: invoiced ${formatMoney(d.sales)}, collected ${formatMoney(d.collected)}`}
                                >
                                    <div
                                        className={cn(
                                            'mx-auto flex h-[calc(100%-1.5rem)] items-end gap-0.5 rounded-sm px-1.5',
                                            hover === i && 'bg-muted/70',
                                        )}
                                    >
                                        {(['sales', 'collected'] as const).map((key) => (
                                            <div
                                                key={key}
                                                className={cn('w-3 rounded-t-[4px] sm:w-5', SERIES[key].className)}
                                                style={{ height: `${(d[key] / max) * 100}%`, minHeight: d[key] > 0 ? 2 : 0 }}
                                            />
                                        ))}
                                    </div>
                                    <div className="text-muted-foreground h-6 pt-1.5 text-center text-[11px]">{d.month.slice(0, 3)}</div>
                                    {hover === i && (
                                        <div className="bg-popover pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 w-max -translate-x-1/2 rounded-md border px-3 py-2 text-xs shadow-md">
                                            <div className="mb-1 font-medium">{d.month}</div>
                                            {(['sales', 'collected'] as const).map((key) => (
                                                <div key={key} className="flex items-center gap-2">
                                                    <span className={cn('size-2 rounded-sm', SERIES[key].className)} />
                                                    <span className="text-muted-foreground">{SERIES[key].label}</span>
                                                    <span className="ml-auto pl-3 font-medium tabular-nums">{formatMoney(d[key])}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                        {empty && (
                            <div className="text-muted-foreground absolute inset-0 bottom-6 flex items-center justify-center text-sm">
                                No invoices or payments in the last 6 months yet.
                            </div>
                        )}
                    </div>
                </div>
            )}
        </Card>
    );
}

/** Unpaid balances by days past due. One measure, so one hue; each value printed beside its bar. */
function AgingCard({ aging, total }: { aging: Stats['aging']; total: number }) {
    const max = Math.max(...aging.map((a) => a.amount), 1);

    return (
        <Card title="Receivables by age">
            {total === 0 ? (
                <Empty text="No outstanding balances." />
            ) : (
                <ul className="space-y-3">
                    {aging.map((a) => (
                        <li key={a.label} className="text-sm">
                            <div className="mb-1 flex justify-between gap-2">
                                <span className="text-muted-foreground">{a.label}</span>
                                <span className="font-medium tabular-nums">{formatMoney(a.amount)}</span>
                            </div>
                            <div className="bg-muted h-2 rounded-full" aria-hidden>
                                <div
                                    className="h-2 rounded-full bg-[#257de0] dark:bg-[#338ced]"
                                    style={{ width: `${(a.amount / max) * 100}%`, minWidth: a.amount > 0 ? 4 : 0 }}
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
