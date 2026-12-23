import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Button } from '@/components/ui/button';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { CircleCheck, Plus } from 'lucide-react';
import { type ReactNode, useState } from 'react';

interface Bucket {
    label: string;
    amount: number;
}

interface Stats {
    today: string;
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
    lastMonth: { until: string; sales: string; collected: string; spent: string };
    gstThisMonth: string | null;
    monthly: { month: string; sales: number; collected: number }[];
    aging: Bucket[];
    payableAging: Bucket[];
    todo: {
        overdueInvoices: { id: number; invoice_number: string; customer_name: string; balance_due: string; days_late: number }[];
        drafts: { count: number; total: string };
        billsDue: { id: number; bill_number: string; vendor_name: string; balance_due: string; days_left: number }[];
    };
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

// Money that is on time is blue. Late money is one red hue that gets stronger the later it is.
const ON_TIME = 'bg-[#257de0] dark:bg-[#338ced]';
const LATE = ['bg-[#ee7468] dark:bg-[#96352f]', 'bg-[#d4463c] dark:bg-[#c24a41]', 'bg-[#a82822] dark:bg-[#e8756b]', 'bg-[#6f1512] dark:bg-[#ffb0a8]'];
const RECEIVABLE_COLOURS = [ON_TIME, ...LATE];
const PAYABLE_COLOURS = [ON_TIME, 'bg-[#8bbcf2] dark:bg-[#1f5d9f]', LATE[2]];

const wholeRupees = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });

/** Rupees without paise, for scanning. The exact amount is one click away on the record. */
const rupees = (value: string | number) => wholeRupees.format(Number(value));

const plural = (n: number, one: string) => `${n} ${n === 1 ? one : `${one}s`}`;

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

            <div className="space-y-8 px-4 py-6 lg:px-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">{auth.company?.name}</h1>
                        <p className="text-muted-foreground mt-0.5 text-sm">
                            {stats ? `${rupees(stats.salesThisYear)} invoiced so far in FY ${stats.financialYear}` : 'Welcome to KhataFlow.'}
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
                        <Ledger stats={stats} />
                        <ThisMonth stats={stats} />

                        <div className="grid gap-x-10 gap-y-8 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                            <div className="order-last min-w-0 xl:order-none">
                                <MonthlyChart data={stats.monthly} />
                            </div>
                            <Todo stats={stats} />
                        </div>

                        <div className="grid gap-x-10 gap-y-8 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                            <RecentInvoices invoices={stats.recentInvoices} today={stats.today} />
                            <TopCustomers customers={stats.topCustomers} total={Number(stats.receivables)} />
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}

/**
 * The two facing pages of a khata: money coming in on the left, money going out on the right,
 * split by the red double rule that ledger books print down the middle.
 */
function Ledger({ stats }: { stats: Stats }) {
    const can = useCan();

    return (
        <section aria-label="Money owed" className="bg-card grid rounded-xl border lg:grid-cols-[minmax(0,3fr)_auto_minmax(0,2fr)]">
            <LedgerPage
                title="To collect from customers"
                total={stats.receivables}
                buckets={stats.aging}
                colours={RECEIVABLE_COLOURS}
                empty="Every invoice is paid."
                note={
                    Number(stats.overdue) > 0 && (
                        <>
                            <strong className="font-semibold text-red-700 dark:text-red-400">{rupees(stats.overdue)} is overdue</strong> on{' '}
                            {plural(stats.overdueCount, 'invoice')}
                        </>
                    )
                }
                href={can('invoices.view') ? route('invoices.index', { status: Number(stats.overdue) > 0 ? 'overdue' : 'unpaid' }) : undefined}
                linkText={Number(stats.overdue) > 0 ? 'See overdue invoices' : 'See unpaid invoices'}
            />
            <div
                aria-hidden
                className="mx-5 h-[5px] border-y border-red-700/60 lg:mx-0 lg:my-5 lg:h-auto lg:w-[5px] lg:border-x lg:border-y-0 dark:border-red-400/50"
            />
            <LedgerPage
                title="To pay vendors"
                total={stats.payables}
                buckets={stats.payableAging}
                colours={PAYABLE_COLOURS}
                empty="No unpaid bills."
                note={
                    Number(stats.payablesOverdue) > 0 ? (
                        <strong className="font-semibold text-red-700 dark:text-red-400">{rupees(stats.payablesOverdue)} is overdue</strong>
                    ) : (
                        'Nothing overdue'
                    )
                }
                href={can('bills.view') ? route('bills.index', { status: 'unpaid' }) : undefined}
                linkText="See unpaid bills"
            />
        </section>
    );
}

function LedgerPage(props: {
    title: string;
    total: string;
    buckets: Bucket[];
    colours: string[];
    empty: string;
    note: ReactNode;
    href?: string;
    linkText: string;
}) {
    const shown = props.buckets.map((b, i) => ({ ...b, colour: props.colours[i] })).filter((b) => b.amount > 0);

    return (
        <div className="p-5 sm:p-6">
            <h2 className="text-sm font-medium">{props.title}</h2>
            <div className="mt-1 text-4xl font-semibold tracking-tight sm:text-5xl">{rupees(props.total)}</div>

            {shown.length === 0 ? (
                <p className="text-muted-foreground mt-3 text-sm">{props.empty}</p>
            ) : (
                <>
                    <p className="text-muted-foreground mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                        {props.note && <span>{props.note}</span>}
                        {props.href && (
                            <Link href={props.href} className="text-foreground underline underline-offset-4">
                                {props.linkText}
                            </Link>
                        )}
                    </p>
                    <div className="mt-6 flex h-4 gap-0.5" aria-hidden>
                        {shown.map((b) => (
                            <div
                                key={b.label}
                                title={`${b.label}: ${formatMoney(b.amount)}`}
                                className={cn('min-w-1.5 first:rounded-l last:rounded-r', b.colour)}
                                style={{ flex: `${b.amount} 1 0` }}
                            />
                        ))}
                    </div>
                    <dl className="mt-3 flex flex-wrap gap-x-8 gap-y-3 text-sm">
                        {shown.map((b) => (
                            <div key={b.label}>
                                <dt className="text-muted-foreground flex items-center gap-1.5">
                                    <span className={cn('size-2.5 rounded-sm', b.colour)} aria-hidden />
                                    {/^\d|^Over /.test(b.label) ? `${b.label} late` : b.label}
                                </dt>
                                <dd className="mt-0.5 font-medium tabular-nums">{rupees(b.amount)}</dd>
                            </div>
                        ))}
                    </dl>
                </>
            )}
        </div>
    );
}

/** Month to date, each compared with the same days of last month. */
function ThisMonth({ stats }: { stats: Stats }) {
    const until = formatDate(stats.lastMonth.until).replace(/ \d{4}$/, '');
    const compare = (now: string, before: string) => {
        const diff = Math.round(Number(now) - Number(before));
        return diff === 0 ? `Same as by ${until}` : `${rupees(Math.abs(diff))} ${diff > 0 ? 'more' : 'less'} than by ${until}`;
    };
    const figures = [
        { label: 'Invoiced this month', value: stats.salesThisMonth, note: compare(stats.salesThisMonth, stats.lastMonth.sales) },
        { label: 'Collected this month', value: stats.collectedThisMonth, note: compare(stats.collectedThisMonth, stats.lastMonth.collected) },
        { label: 'Spent this month', value: stats.spentThisMonth, note: compare(stats.spentThisMonth, stats.lastMonth.spent) },
        ...(stats.gstThisMonth === null ? [] : [{ label: 'GST to pay for this month', value: stats.gstThisMonth, note: 'After input tax credit' }]),
    ];

    return (
        <dl className={cn('grid grid-cols-2 gap-x-6 gap-y-6 sm:gap-x-10 lg:px-6', figures.length === 4 ? 'xl:grid-cols-4' : 'xl:grid-cols-3')}>
            {figures.map((f) => (
                <div key={f.label}>
                    <dt className="text-muted-foreground text-sm">{f.label}</dt>
                    <dd className="mt-1 text-2xl font-semibold tracking-tight">{rupees(f.value)}</dd>
                    <dd className="text-muted-foreground mt-1 text-sm">{f.note}</dd>
                </div>
            ))}
        </dl>
    );
}

function Section({ title, note, action, children }: { title: string; note?: string; action?: ReactNode; children: ReactNode }) {
    return (
        <section className="min-w-0">
            <div className="mb-4 flex items-start justify-between gap-4 border-b pb-3">
                <div>
                    <h2 className="font-semibold">{title}</h2>
                    {note && <p className="text-muted-foreground mt-0.5 text-sm">{note}</p>}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

const quietLink = 'text-muted-foreground hover:text-foreground shrink-0 text-sm underline-offset-4 hover:underline';

/** The work waiting for someone: money to chase, drafts to send, bills to pay. */
function Todo({ stats }: { stats: Stats }) {
    const can = useCan();
    const { overdueInvoices, drafts, billsDue } = stats.todo;
    const rows: { key: string; href?: string; title: string; detail: string; amount: string; late?: boolean }[] = [
        ...overdueInvoices.map((i) => ({
            key: `i${i.id}`,
            href: can('invoices.view') ? route('invoices.show', i.id) : undefined,
            title: `Follow up with ${i.customer_name}`,
            detail: `${i.invoice_number} is ${plural(i.days_late, 'day')} late`,
            amount: i.balance_due,
            late: true,
        })),
        ...billsDue.map((b) => ({
            key: `b${b.id}`,
            href: route('bills.show', b.id),
            title: `Pay ${b.vendor_name}`,
            detail:
                b.days_left < 0
                    ? `Bill ${b.bill_number} is ${plural(-b.days_left, 'day')} late`
                    : `Bill ${b.bill_number} is due ${b.days_left === 0 ? 'today' : b.days_left === 1 ? 'tomorrow' : `in ${b.days_left} days`}`,
            amount: b.balance_due,
            late: b.days_left < 0,
        })),
        ...(drafts.count > 0
            ? [
                  {
                      key: 'drafts',
                      href: can('invoices.view') ? route('invoices.index', { status: 'draft' }) : undefined,
                      title: `Send ${plural(drafts.count, 'draft invoice')}`,
                      detail: 'Customers cannot see drafts',
                      amount: drafts.total,
                  },
              ]
            : []),
    ];
    const more = stats.overdueCount - overdueInvoices.length;

    return (
        <Section title="What to do next">
            {rows.length === 0 ? (
                <p className="text-muted-foreground flex items-center gap-2 py-6 text-sm">
                    <CircleCheck className="size-4" aria-hidden /> You are up to date. Nothing to chase, send or pay this week.
                </p>
            ) : (
                <ul className="-mx-2 -mt-2">
                    {rows.map((r) => {
                        const body = (
                            <>
                                <span className="min-w-0">
                                    <span className="block font-medium">{r.title}</span>
                                    <span className={cn('block text-sm', r.late ? 'text-red-700 dark:text-red-400' : 'text-muted-foreground')}>
                                        {r.detail}
                                    </span>
                                </span>
                                <span className="font-medium tabular-nums">{rupees(r.amount)}</span>
                            </>
                        );
                        const row = 'flex items-start justify-between gap-4 rounded-md px-2 py-2.5';
                        return (
                            <li key={r.key}>
                                {r.href ? (
                                    <Link href={r.href} className={cn(row, 'hover:bg-muted focus-visible:bg-muted')}>
                                        {body}
                                    </Link>
                                ) : (
                                    <div className={row}>{body}</div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
            {more > 0 && can('invoices.view') && (
                <Link href={route('invoices.index', { status: 'overdue' })} className={quietLink}>
                    See {more} more overdue
                </Link>
            )}
        </Section>
    );
}

function TopCustomers({ customers, total }: { customers: Stats['topCustomers']; total: number }) {
    const max = Math.max(...customers.map((c) => Number(c.balance)), 1);
    const top = customers[0];

    return (
        <Section
            title="Who owes the most"
            note={top && customers.length > 1 ? `${top.name} is ${Math.round((Number(top.balance) / total) * 100)}% of what you are owed` : undefined}
        >
            {customers.length === 0 ? (
                <p className="text-muted-foreground py-6 text-sm">No customer owes you money.</p>
            ) : (
                <ul className="space-y-4">
                    {customers.map((c) => (
                        <li key={c.contact_id}>
                            <div className="flex justify-between gap-4 text-sm">
                                <span>
                                    <span className="font-medium">{c.name}</span>{' '}
                                    <span className="text-muted-foreground">{plural(c.invoices, 'invoice')}</span>
                                </span>
                                <span className="font-medium tabular-nums">{rupees(c.balance)}</span>
                            </div>
                            <div
                                aria-hidden
                                className={cn('mt-1.5 h-2 rounded-r', ON_TIME)}
                                style={{ width: `${(Number(c.balance) / max) * 100}%`, minWidth: 4 }}
                            />
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

function RecentInvoices({ invoices, today }: { invoices: Stats['recentInvoices']; today: string }) {
    const can = useCan();

    return (
        <Section
            title="Recent invoices"
            action={
                can('invoices.view') && (
                    <Link href={route('invoices.index')} className={quietLink}>
                        See all
                    </Link>
                )
            }
        >
            {invoices.length === 0 ? (
                <p className="text-muted-foreground py-6 text-sm">No invoices yet. Your first one will show up here.</p>
            ) : (
                <table className="-mt-2 w-full text-sm">
                    <thead className="sr-only">
                        <tr>
                            <th>Invoice</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {invoices.map((i) => (
                            <tr key={i.id}>
                                <td className="py-3 pr-3">
                                    <div className="font-medium">{i.customer_name}</div>
                                    {can('invoices.view') ? (
                                        <Link
                                            href={route('invoices.show', i.id)}
                                            className="text-muted-foreground underline-offset-4 hover:underline"
                                        >
                                            {i.invoice_number}
                                        </Link>
                                    ) : (
                                        <span className="text-muted-foreground">{i.invoice_number}</span>
                                    )}
                                </td>
                                <td className="text-muted-foreground hidden py-3 pr-3 whitespace-nowrap sm:table-cell">
                                    {formatDate(i.invoice_date)}
                                </td>
                                <td className="py-3 pr-3">
                                    <InvoiceStatusBadge
                                        status={['sent', 'partially_paid'].includes(i.status) && i.due_date < today ? 'overdue' : i.status}
                                    />
                                </td>
                                <td className="py-3 text-right font-medium tabular-nums">{rupees(i.total)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </Section>
    );
}

/** Invoiced vs collected per month: grouped columns with a legend, hover/focus tooltip and a table view. */
function MonthlyChart({ data }: { data: Stats['monthly'] }) {
    const [hover, setHover] = useState<number | null>(null);
    const [asTable, setAsTable] = useState(false);
    const max = niceMax(Math.max(...data.flatMap((d) => [d.sales, d.collected])));
    const ticks = [4, 3, 2, 1, 0].map((i) => (max / 4) * i);
    const sum = (key: 'sales' | 'collected') => data.reduce((t, d) => t + d[key], 0);
    const empty = sum('sales') === 0 && sum('collected') === 0;

    return (
        <Section
            title="Invoiced and collected"
            note={empty ? 'Last 6 months' : `${rupees(sum('collected'))} came in against ${rupees(sum('sales'))} invoiced in the last 6 months`}
            action={
                <button type="button" onClick={() => setAsTable(!asTable)} className={cn(quietLink, 'cursor-pointer')}>
                    {asTable ? 'Show chart' : 'Show table'}
                </button>
            }
        >
            {asTable ? (
                <table className="w-full text-sm">
                    <thead className="text-muted-foreground text-left">
                        <tr>
                            <th className="py-2 font-medium">Month</th>
                            <th className="py-2 text-right font-medium">Invoiced</th>
                            <th className="py-2 text-right font-medium">Collected</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y">
                        {data.map((d) => (
                            <tr key={d.month}>
                                <td className="py-2">{d.month}</td>
                                <td className="py-2 text-right tabular-nums">{formatMoney(d.sales)}</td>
                                <td className="py-2 text-right tabular-nums">{formatMoney(d.collected)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            ) : (
                <>
                    <div className="text-muted-foreground mb-5 flex gap-5 text-sm">
                        {Object.values(SERIES).map((s) => (
                            <span key={s.label} className="flex items-center gap-1.5">
                                <span className={cn('size-2.5 rounded-sm', s.className)} aria-hidden /> {s.label}
                            </span>
                        ))}
                    </div>
                    <div className="flex gap-3">
                        <div className="text-muted-foreground flex h-72 flex-col justify-between pb-7 text-right text-xs tabular-nums" aria-hidden>
                            {ticks.map((t) => (
                                <span key={t} className="h-0 leading-none">
                                    <span className="block -translate-y-1/2">{compact(t)}</span>
                                </span>
                            ))}
                        </div>
                        <div className="relative flex-1">
                            <div className="pointer-events-none absolute inset-x-0 top-0 bottom-7 flex flex-col justify-between" aria-hidden>
                                {ticks.map((t) => (
                                    <div key={t} className="h-0 border-t" />
                                ))}
                            </div>
                            <div className="relative flex h-72 items-end">
                                {data.map((d, i) => (
                                    <div
                                        key={d.month}
                                        role="img"
                                        className="focus-visible:ring-ring relative flex h-full flex-1 flex-col justify-end rounded-sm outline-none focus-visible:ring-2"
                                        onMouseEnter={() => setHover(i)}
                                        onMouseLeave={() => setHover(null)}
                                        onFocus={() => setHover(i)}
                                        onBlur={() => setHover(null)}
                                        tabIndex={0}
                                        aria-label={`${d.month}: invoiced ${formatMoney(d.sales)}, collected ${formatMoney(d.collected)}`}
                                    >
                                        <div
                                            className={cn(
                                                'flex h-[calc(100%-1.75rem)] items-end justify-center gap-0.5 transition-opacity motion-reduce:transition-none',
                                                hover !== null && hover !== i && 'opacity-40',
                                            )}
                                        >
                                            {(['sales', 'collected'] as const).map((key) => (
                                                <div
                                                    key={key}
                                                    className={cn('w-[28%] max-w-9 rounded-t-[4px]', SERIES[key].className)}
                                                    style={{ height: `${(d[key] / max) * 100}%`, minHeight: d[key] > 0 ? 2 : 0 }}
                                                />
                                            ))}
                                        </div>
                                        <div className="text-muted-foreground h-7 pt-2 text-center text-xs">{d.month.slice(0, 3)}</div>
                                        {hover === i && (
                                            <div
                                                className={cn(
                                                    'bg-popover pointer-events-none absolute top-0 z-10 w-max rounded-md border px-3 py-2 text-sm shadow-md',
                                                    i < data.length / 2 ? 'left-[90%]' : 'right-[90%]',
                                                )}
                                            >
                                                <div className="mb-1 font-medium">{d.month}</div>
                                                {(['sales', 'collected'] as const).map((key) => (
                                                    <div key={key} className="flex items-center gap-2">
                                                        <span className={cn('size-2.5 rounded-sm', SERIES[key].className)} />
                                                        <span className="text-muted-foreground">{SERIES[key].label}</span>
                                                        <span className="ml-auto pl-4 font-medium tabular-nums">{formatMoney(d[key])}</span>
                                                    </div>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                            {empty && (
                                <div className="text-muted-foreground absolute inset-0 bottom-7 flex items-center justify-center text-sm">
                                    No invoices or payments in the last 6 months yet.
                                </div>
                            )}
                        </div>
                    </div>
                </>
            )}
        </Section>
    );
}
