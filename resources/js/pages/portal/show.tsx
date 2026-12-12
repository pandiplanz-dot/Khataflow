import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Button } from '@/components/ui/button';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Head, router, usePage } from '@inertiajs/react';
import { Check, FileText, X } from 'lucide-react';
import { useState } from 'react';

interface Props {
    token: string;
    company: {
        name: string;
        gstin: string | null;
        address: string[];
        email: string | null;
        phone: string | null;
        logo_url: string | null;
        bank: Record<string, string>;
    };
    customer: { display_name: string; gstin: string | null };
    summary: { outstanding: string; overdue: string };
    invoices: {
        id: number;
        invoice_number: string;
        invoice_date: string;
        due_date: string;
        total: string;
        balance_due: string;
        display_status: string;
    }[];
    estimates: {
        id: number;
        estimate_number: string;
        estimate_date: string;
        expiry_date: string;
        total: string;
        status: string;
        display_status: string;
    }[];
    creditNotes: { id: number; credit_note_number: string; credit_note_date: string; total: string }[];
    payments: { id: number; payment_number: string; payment_date: string; mode: string | null; amount: string }[];
}

type Tab = 'invoices' | 'estimates' | 'payments' | 'credit-notes';

export default function Portal({ token, company, customer, summary, invoices, estimates, creditNotes, payments }: Props) {
    const flash = (usePage().props as { flash?: { success?: string; error?: string } }).flash;
    const [tab, setTab] = useState<Tab>('invoices');
    const awaiting = estimates.filter((e) => e.display_status === 'sent');

    const tabs: { value: Tab; label: string; count: number }[] = [
        { value: 'invoices', label: 'Invoices', count: invoices.length },
        { value: 'estimates', label: 'Estimates', count: estimates.length },
        { value: 'payments', label: 'Payments', count: payments.length },
        { value: 'credit-notes', label: 'Credit notes', count: creditNotes.length },
    ];

    const respond = (id: number, action: 'accept' | 'decline') => {
        if (action === 'decline' && !confirm('Decline this estimate?')) return;
        router.post(route('portal.estimates.respond', [token, id]), { action }, { preserveScroll: true });
    };

    return (
        <div className="bg-muted/30 min-h-screen">
            <Head title={`${company.name} · Your account`}>
                <meta name="robots" content="noindex, nofollow" />
            </Head>
            <header className="bg-background border-b">
                <div className="mx-auto flex max-w-5xl items-center gap-4 px-4 py-5">
                    {company.logo_url && <img src={company.logo_url} alt="" className="h-10 w-auto" />}
                    <div className="min-w-0">
                        <div className="truncate text-lg font-semibold">{company.name}</div>
                        <div className="text-muted-foreground truncate text-xs">
                            {[company.gstin && `GSTIN ${company.gstin}`, company.phone, company.email].filter(Boolean).join(' · ')}
                        </div>
                    </div>
                </div>
            </header>

            <main className="mx-auto max-w-5xl space-y-6 px-4 py-6">
                {flash?.success && (
                    <p
                        role="status"
                        className="rounded-lg border border-green-300 bg-green-50 px-4 py-2 text-sm text-green-900 dark:border-green-900 dark:bg-green-950 dark:text-green-200"
                    >
                        {flash.success}
                    </p>
                )}
                {flash?.error && (
                    <p
                        role="alert"
                        className="rounded-lg border border-red-300 bg-red-50 px-4 py-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
                    >
                        {flash.error}
                    </p>
                )}

                <div>
                    <h1 className="text-xl font-semibold tracking-tight">Hello, {customer.display_name}</h1>
                    <p className="text-muted-foreground text-sm">
                        Your account with {company.name}. This page is private to you; please do not share the link.
                    </p>
                </div>

                <div className="grid gap-3 sm:grid-cols-3">
                    <Tile label="Total due" value={formatMoney(summary.outstanding)} />
                    <Tile
                        label="Overdue"
                        value={formatMoney(summary.overdue)}
                        tone={Number(summary.overdue) > 0 ? 'text-red-700 dark:text-red-400' : undefined}
                    />
                    <Tile label="Estimates awaiting your reply" value={String(awaiting.length)} />
                </div>

                {Number(summary.outstanding) > 0 && Object.keys(company.bank).length > 0 && (
                    <section className="bg-background rounded-lg border p-4">
                        <h2 className="mb-2 text-sm font-semibold">How to pay</h2>
                        <dl className="grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                            {Object.entries(company.bank).map(([label, value]) => (
                                <div key={label} className="flex gap-2">
                                    <dt className="text-muted-foreground w-32 shrink-0">{label}</dt>
                                    <dd className="font-medium break-all">{value}</dd>
                                </div>
                            ))}
                        </dl>
                        <p className="text-muted-foreground mt-2 text-xs">Please quote the invoice number with your payment.</p>
                    </section>
                )}

                <div className="bg-background flex flex-wrap gap-1 self-start rounded-lg border p-1" role="tablist" aria-label="Documents">
                    {tabs.map((t) => (
                        <button
                            key={t.value}
                            role="tab"
                            aria-selected={tab === t.value}
                            onClick={() => setTab(t.value)}
                            className={cn(
                                'rounded-md px-3 py-1 text-sm font-medium transition-colors',
                                tab === t.value ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {t.label} <span className="opacity-70">{t.count}</span>
                        </button>
                    ))}
                </div>

                <div className="bg-background overflow-x-auto rounded-lg border">
                    {tab === 'invoices' && (
                        <Table empty="No invoices yet." head={['Date', 'Invoice #', 'Due', 'Status', 'Amount', 'Balance', '']}>
                            {invoices.map((i) => (
                                <tr key={i.id}>
                                    <td className="px-4 py-2">{formatDate(i.invoice_date)}</td>
                                    <td className="px-4 py-2 font-medium">{i.invoice_number}</td>
                                    <td className="px-4 py-2">{formatDate(i.due_date)}</td>
                                    <td className="px-4 py-2">
                                        <InvoiceStatusBadge status={i.display_status} />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(i.total)}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(i.balance_due)}</td>
                                    <td className="px-4 py-2 text-right">
                                        <PdfLink href={route('portal.invoices.pdf', [token, i.id])} label={`Invoice ${i.invoice_number} PDF`} />
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    )}
                    {tab === 'estimates' && (
                        <Table empty="No estimates." head={['Date', 'Estimate #', 'Valid until', 'Status', 'Amount', '']}>
                            {estimates.map((e) => (
                                <tr key={e.id}>
                                    <td className="px-4 py-2">{formatDate(e.estimate_date)}</td>
                                    <td className="px-4 py-2 font-medium">{e.estimate_number}</td>
                                    <td className="px-4 py-2">{formatDate(e.expiry_date)}</td>
                                    <td className="px-4 py-2">
                                        <InvoiceStatusBadge status={e.display_status} />
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(e.total)}</td>
                                    <td className="px-4 py-2 text-right whitespace-nowrap">
                                        {e.display_status === 'sent' && (
                                            <>
                                                <Button size="sm" className="mr-1" onClick={() => respond(e.id, 'accept')}>
                                                    <Check className="size-4" /> Accept
                                                </Button>
                                                <Button size="sm" variant="outline" className="mr-1" onClick={() => respond(e.id, 'decline')}>
                                                    <X className="size-4" /> Decline
                                                </Button>
                                            </>
                                        )}
                                        <PdfLink href={route('portal.estimates.pdf', [token, e.id])} label={`Estimate ${e.estimate_number} PDF`} />
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    )}
                    {tab === 'payments' && (
                        <Table empty="No payments recorded yet." head={['Date', 'Receipt #', 'Mode', 'Amount']}>
                            {payments.map((p) => (
                                <tr key={p.id}>
                                    <td className="px-4 py-2">{formatDate(p.payment_date)}</td>
                                    <td className="px-4 py-2 font-medium">{p.payment_number}</td>
                                    <td className="px-4 py-2">{p.mode ?? '—'}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(p.amount)}</td>
                                </tr>
                            ))}
                        </Table>
                    )}
                    {tab === 'credit-notes' && (
                        <Table empty="No credit notes." head={['Date', 'Credit note #', 'Amount', '']}>
                            {creditNotes.map((n) => (
                                <tr key={n.id}>
                                    <td className="px-4 py-2">{formatDate(n.credit_note_date)}</td>
                                    <td className="px-4 py-2 font-medium">{n.credit_note_number}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{formatMoney(n.total)}</td>
                                    <td className="px-4 py-2 text-right">
                                        <PdfLink
                                            href={route('portal.credit-notes.pdf', [token, n.id])}
                                            label={`Credit note ${n.credit_note_number} PDF`}
                                        />
                                    </td>
                                </tr>
                            ))}
                        </Table>
                    )}
                </div>

                {company.address.length > 0 && <p className="text-muted-foreground text-xs">{[company.name, ...company.address].join(', ')}</p>}
            </main>
        </div>
    );
}

function Tile({ label, value, tone }: { label: string; value: string; tone?: string }) {
    return (
        <div className="bg-background rounded-lg border px-4 py-3">
            <div className="text-muted-foreground text-xs">{label}</div>
            <div className={cn('mt-1 text-lg font-semibold tabular-nums', tone)}>{value}</div>
        </div>
    );
}

function Table({ head, empty, children }: { head: string[]; empty: string; children: React.ReactNode[] }) {
    if (children.length === 0) return <p className="text-muted-foreground px-4 py-8 text-center text-sm">{empty}</p>;

    return (
        <table className="w-full text-sm whitespace-nowrap">
            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                <tr>
                    {head.map((h, i) => (
                        <th key={i} className={cn('px-4 py-2 font-medium', ['Amount', 'Balance'].includes(h) && 'text-right')}>
                            {h}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody className="divide-y">{children}</tbody>
        </table>
    );
}

function PdfLink({ href, label }: { href: string; label: string }) {
    return (
        <Button size="sm" variant="ghost" asChild>
            <a href={href} target="_blank" rel="noreferrer noopener" aria-label={label}>
                <FileText className="size-4" /> PDF
            </a>
        </Button>
    );
}
