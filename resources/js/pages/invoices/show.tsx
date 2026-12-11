import { type Activity, ActivityEntry, formatWhen } from '@/components/activity-list';
import { DocumentPreview, type PreviewCompany, type PreviewDocument } from '@/components/document-preview';
import InputError from '@/components/input-error';
import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { BellRing, Download, EllipsisVertical, FileText, IndianRupee, Mail, Pencil, Send } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Invoice extends PreviewDocument {
    id: number;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    status: string;
    display_status: string;
    amount_paid: string;
    credits_applied: string;
    estimate: { id: number; estimate_number: string } | null;
    balance_due: string;
    sent_at: string | null;
}

interface PaymentRow {
    id: number;
    payment_number: string;
    payment_date: string;
    mode: string | null;
    reference: string | null;
    amount: string;
}

interface Props {
    invoice: Invoice;
    company: PreviewCompany;
    payments: PaymentRow[];
    creditNotes: { id: number; credit_note_number: string; credit_note_date: string; reason: string; total: string }[];
    amountInWords: string;
    canEdit: boolean;
    email: { to: string; subject: string; message: string };
    history: Activity[];
    reminder: { subject: string; body: string } | null;
    reminders: { id: number; sent_to: string; sent_at: string; kind: string }[];
}

type Confirm = 'void' | 'delete' | null;

export default function InvoiceShow({ invoice, company, payments, creditNotes, amountInWords, canEdit, email, history, reminder, reminders }: Props) {
    const can = useCan();
    const [sending, setSending] = useState(false);
    const [reminding, setReminding] = useState(false);
    const [confirm, setConfirm] = useState<Confirm>(null);
    const unpaid = ['sent', 'partially_paid'].includes(invoice.status);
    const settled = payments.length > 0 || creditNotes.length > 0;

    const runConfirm = () => {
        if (confirm === 'void') router.post(route('invoices.void', invoice.id), {}, { preserveScroll: true, onFinish: () => setConfirm(null) });
        if (confirm === 'delete') router.delete(route('invoices.destroy', invoice.id), { onFinish: () => setConfirm(null) });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Invoices', href: route('invoices.index') },
                { title: invoice.invoice_number, href: route('invoices.show', invoice.id) },
            ]}
        >
            <Head title={invoice.invoice_number} />

            <div className="space-y-6 px-4 py-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-xl font-semibold tracking-tight">{invoice.invoice_number}</h1>
                            <InvoiceStatusBadge status={invoice.display_status} />
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {invoice.customer_name} · {formatMoney(invoice.total)}
                            {Number(invoice.balance_due) > 0 &&
                                invoice.status !== 'void' &&
                                ` · ${formatMoney(invoice.balance_due)} due ${formatDate(invoice.due_date)}`}
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {canEdit && can('invoices.edit') && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('invoices.edit', invoice.id)}>
                                    <Pencil className="size-4" /> Edit
                                </Link>
                            </Button>
                        )}
                        {invoice.status === 'draft' && can('invoices.edit') && (
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => router.post(route('invoices.mark-sent', invoice.id), {}, { preserveScroll: true })}
                            >
                                <Send className="size-4" /> Mark as sent
                            </Button>
                        )}
                        {invoice.status !== 'void' && can('invoices.send') && (
                            <Button variant="outline" size="sm" onClick={() => setSending(true)}>
                                <Mail className="size-4" /> Email
                            </Button>
                        )}
                        {unpaid && reminder && can('invoices.send') && (
                            <Button variant="outline" size="sm" onClick={() => setReminding(true)}>
                                <BellRing className="size-4" /> Send reminder
                            </Button>
                        )}
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('invoices.pdf', invoice.id)} target="_blank" rel="noreferrer">
                                <FileText className="size-4" /> PDF
                            </a>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('invoices.pdf', { invoice: invoice.id, download: 1 })}>
                                <Download className="size-4" /> Download
                            </a>
                        </Button>
                        {unpaid && can('payments.create') && (
                            <Button size="sm" asChild>
                                <Link href={route('payments.create', { invoice: invoice.id })}>
                                    <IndianRupee className="size-4" /> Record payment
                                </Link>
                            </Button>
                        )}
                        {((invoice.status !== 'void' && invoice.status !== 'draft' && !settled && can('invoices.edit')) ||
                            (unpaid && can('credit_notes.create')) ||
                            (invoice.status === 'draft' && can('invoices.delete'))) && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="icon" className="size-8" aria-label="More actions">
                                        <EllipsisVertical className="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    {unpaid && can('credit_notes.create') && (
                                        <DropdownMenuItem asChild>
                                            <Link href={route('credit-notes.create', { invoice: invoice.id })}>Create credit note</Link>
                                        </DropdownMenuItem>
                                    )}
                                    {invoice.status !== 'void' && invoice.status !== 'draft' && !settled && can('invoices.edit') && (
                                        <DropdownMenuItem onSelect={() => setConfirm('void')}>Void invoice</DropdownMenuItem>
                                    )}
                                    {invoice.status === 'draft' && can('invoices.delete') && (
                                        <DropdownMenuItem className="text-red-600" onSelect={() => setConfirm('delete')}>
                                            Delete draft
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </div>

                <DocumentPreview
                    doc={invoice}
                    company={company}
                    title={invoice.charges_tax ? 'TAX INVOICE' : 'BILL OF SUPPLY'}
                    number={invoice.invoice_number}
                    subtitles={invoice.estimate ? [`From estimate ${invoice.estimate.estimate_number}`] : []}
                    dates={[
                        ['Invoice date', invoice.invoice_date],
                        ['Due date', invoice.due_date],
                    ]}
                    amountInWords={amountInWords}
                    deductions={[
                        ...(Number(invoice.amount_paid) > 0 ? ([['Payments received', invoice.amount_paid]] as [string, string][]) : []),
                        ...(Number(invoice.credits_applied) > 0 ? ([['Credit notes', invoice.credits_applied]] as [string, string][]) : []),
                    ]}
                    balanceDue={invoice.balance_due}
                />

                {creditNotes.length > 0 && (
                    <div className="max-w-5xl space-y-3">
                        <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Credit notes</h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm whitespace-nowrap">
                                <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Date</th>
                                        <th className="px-4 py-2 font-medium">Credit note #</th>
                                        <th className="px-4 py-2 font-medium">Reason</th>
                                        <th className="px-4 py-2 text-right font-medium">Amount</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {creditNotes.map((n) => (
                                        <tr key={n.id}>
                                            <td className="px-4 py-2">{formatDate(n.credit_note_date)}</td>
                                            <td className="px-4 py-2">
                                                {can('credit_notes.view') ? (
                                                    <Link href={route('credit-notes.show', n.id)} className="font-medium hover:underline">
                                                        {n.credit_note_number}
                                                    </Link>
                                                ) : (
                                                    n.credit_note_number
                                                )}
                                            </td>
                                            <td className="px-4 py-2">{n.reason}</td>
                                            <td className="px-4 py-2 text-right tabular-nums">{formatMoney(n.total)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {payments.length > 0 && (
                    <div className="max-w-5xl space-y-3">
                        <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Payments received</h2>
                        <div className="overflow-x-auto rounded-lg border">
                            <table className="w-full text-sm whitespace-nowrap">
                                <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">Date</th>
                                        <th className="px-4 py-2 font-medium">Payment #</th>
                                        <th className="px-4 py-2 font-medium">Mode</th>
                                        <th className="px-4 py-2 font-medium">Reference</th>
                                        <th className="px-4 py-2 text-right font-medium">Amount</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {payments.map((p) => (
                                        <tr key={p.id}>
                                            <td className="px-4 py-2">{formatDate(p.payment_date)}</td>
                                            <td className="px-4 py-2">{p.payment_number}</td>
                                            <td className="px-4 py-2">{p.mode ?? '—'}</td>
                                            <td className="px-4 py-2">{p.reference ?? '—'}</td>
                                            <td className="px-4 py-2 text-right tabular-nums">{formatMoney(p.amount)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}

                {reminders.length > 0 && (
                    <div className="max-w-5xl space-y-3">
                        <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Reminders sent</h2>
                        <ul className="divide-y rounded-lg border text-sm">
                            {reminders.map((r) => (
                                <li key={r.id} className="flex flex-wrap justify-between gap-2 px-4 py-2">
                                    <span>
                                        {r.kind} · to {r.sent_to}
                                    </span>
                                    <span className="text-muted-foreground">{formatWhen(r.sent_at)}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                {history.length > 0 && (
                    <div className="max-w-5xl space-y-3">
                        <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">History</h2>
                        <ol className="space-y-3 border-l pl-4">
                            {history.map((a) => (
                                <li key={a.id}>
                                    <ActivityEntry a={a} showSubject={false} />
                                </li>
                            ))}
                        </ol>
                    </div>
                )}
            </div>

            {sending && <SendDialog invoiceId={invoice.id} defaults={email} onClose={() => setSending(false)} />}
            {reminding && reminder && (
                <SendDialog
                    invoiceId={invoice.id}
                    defaults={{ to: email.to, subject: reminder.subject, message: reminder.body }}
                    reminder
                    onClose={() => setReminding(false)}
                />
            )}

            <Dialog open={confirm !== null} onOpenChange={(o) => !o && setConfirm(null)}>
                <DialogContent>
                    <DialogTitle>{confirm === 'void' ? `Void ${invoice.invoice_number}?` : `Delete draft ${invoice.invoice_number}?`}</DialogTitle>
                    <DialogDescription>
                        {confirm === 'void'
                            ? 'The invoice stays in your records with its number, but is no longer owed and is left out of reports. This cannot be undone.'
                            : 'The draft is removed permanently. Its number may be skipped in your series.'}
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button variant="destructive" onClick={runConfirm}>
                            {confirm === 'void' ? 'Void invoice' : 'Delete draft'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

function SendDialog({
    invoiceId,
    defaults,
    reminder = false,
    onClose,
}: {
    invoiceId: number;
    defaults: Props['email'];
    reminder?: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, errors, processing } = useForm({ to: defaults.to, cc: '', subject: defaults.subject, message: defaults.message });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route(reminder ? 'invoices.remind' : 'invoices.send', invoiceId), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <DialogTitle>{reminder ? 'Send payment reminder' : 'Email invoice'}</DialogTitle>
                <DialogDescription>
                    {reminder
                        ? 'The invoice PDF is attached. The reminder is recorded on the invoice.'
                        : 'The invoice PDF is attached. A draft invoice is marked as sent.'}
                </DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="mail-to">To</Label>
                            <Input id="mail-to" type="email" value={data.to} onChange={(e) => setData('to', e.target.value)} required />
                            <InputError message={errors.to} />
                        </div>
                        {!reminder && (
                            <div className="grid content-start gap-1.5">
                                <Label htmlFor="mail-cc">Cc</Label>
                                <Input id="mail-cc" type="email" value={data.cc} onChange={(e) => setData('cc', e.target.value)} />
                                <InputError message={errors.cc} />
                            </div>
                        )}
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="mail-subject">Subject</Label>
                        <Input id="mail-subject" value={data.subject} onChange={(e) => setData('subject', e.target.value)} required />
                        <InputError message={errors.subject} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="mail-message">Message</Label>
                        <Textarea id="mail-message" value={data.message} onChange={(e) => setData('message', e.target.value)} rows={8} required />
                        <InputError message={errors.message} />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="secondary" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            <Send className="size-4" /> Send
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
