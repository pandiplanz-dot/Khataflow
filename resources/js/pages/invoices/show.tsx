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
import { formatMoney, formatPercent } from '@/lib/money';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Download, EllipsisVertical, FileText, IndianRupee, Mail, Pencil, Send } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Line {
    id: number;
    name: string;
    description: string | null;
    hsn_sac: string | null;
    unit: string | null;
    quantity: string;
    rate: string;
    discount_percent: string;
    tax_preference: string;
    tax_rate: string;
    taxable_amount: string;
    cgst_amount: string;
    sgst_amount: string;
    igst_amount: string;
}

interface Invoice {
    id: number;
    invoice_number: string;
    invoice_date: string;
    due_date: string;
    status: string;
    display_status: string;
    is_inter_state: boolean;
    charges_tax: boolean;
    customer_name: string;
    customer_gstin: string | null;
    billing_address: string | null;
    shipping_address: string | null;
    place_of_supply: { name: string; gst_code: string } | null;
    subtotal: string;
    cgst_total: string;
    sgst_total: string;
    igst_total: string;
    round_off: string;
    total: string;
    amount_paid: string;
    balance_due: string;
    customer_notes: string | null;
    terms: string | null;
    sent_at: string | null;
    items: Line[];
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
    company: { name: string; gstin: string | null; address: string[]; logo_url: string | null };
    payments: PaymentRow[];
    amountInWords: string;
    canEdit: boolean;
    email: { to: string; subject: string; message: string };
}

type Confirm = 'void' | 'delete' | null;

export default function InvoiceShow({ invoice, company, payments, amountInWords, canEdit, email }: Props) {
    const can = useCan();
    const [sending, setSending] = useState(false);
    const [confirm, setConfirm] = useState<Confirm>(null);
    const unpaid = ['sent', 'partially_paid'].includes(invoice.status);
    const inter = invoice.is_inter_state;
    const tax = invoice.charges_tax;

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
                        {((invoice.status !== 'void' && payments.length === 0 && can('invoices.edit')) ||
                            (invoice.status === 'draft' && can('invoices.delete'))) && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="icon" className="size-8" aria-label="More actions">
                                        <EllipsisVertical className="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    {invoice.status !== 'void' && invoice.status !== 'draft' && payments.length === 0 && can('invoices.edit') && (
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

                {/* On-screen copy of the printed invoice. */}
                <div className="max-w-5xl overflow-x-auto rounded-lg border bg-white p-6 text-[13px] text-neutral-800 shadow-xs sm:p-8 dark:bg-neutral-950 dark:text-neutral-200">
                    <div className="flex flex-col justify-between gap-6 sm:flex-row">
                        <div>
                            {company.logo_url && <img src={company.logo_url} alt="" className="mb-2 max-h-14 max-w-40 object-contain" />}
                            <div className="text-base font-semibold">{company.name}</div>
                            {company.address.map((l) => (
                                <div key={l} className="text-neutral-500">
                                    {l}
                                </div>
                            ))}
                            {company.gstin && <div className="mt-1">GSTIN {company.gstin}</div>}
                        </div>
                        <div className="sm:text-right">
                            <div className="text-xl font-bold tracking-wide">{tax ? 'TAX INVOICE' : 'BILL OF SUPPLY'}</div>
                            <div className="mt-1"># {invoice.invoice_number}</div>
                            <div className="mt-3 grid grid-cols-[auto_auto] justify-start gap-x-4 gap-y-0.5 text-left sm:justify-end">
                                <span className="text-neutral-500">Invoice date</span>
                                <span>{formatDate(invoice.invoice_date)}</span>
                                <span className="text-neutral-500">Due date</span>
                                <span>{formatDate(invoice.due_date)}</span>
                                <span className="text-neutral-500">Place of supply</span>
                                <span>
                                    {invoice.place_of_supply
                                        ? `${invoice.place_of_supply.name} (${invoice.place_of_supply.gst_code})`
                                        : 'Outside India'}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div className="mt-6 grid gap-6 sm:grid-cols-2">
                        <div>
                            <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Bill to</div>
                            <div className="font-semibold">{invoice.customer_name}</div>
                            <div className="whitespace-pre-line text-neutral-600 dark:text-neutral-400">{invoice.billing_address}</div>
                            {invoice.customer_gstin && <div className="mt-1">GSTIN {invoice.customer_gstin}</div>}
                        </div>
                        <div>
                            <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Ship to</div>
                            <div className="whitespace-pre-line text-neutral-600 dark:text-neutral-400">
                                {invoice.shipping_address || invoice.billing_address}
                            </div>
                        </div>
                    </div>

                    <table className="mt-6 w-full min-w-[640px] border-collapse">
                        <thead>
                            <tr className="border-y bg-neutral-50 text-left text-[11px] tracking-wide text-neutral-500 uppercase dark:bg-neutral-900">
                                <th className="px-2 py-2 font-medium">#</th>
                                <th className="px-2 py-2 font-medium">Item</th>
                                <th className="px-2 py-2 font-medium">HSN/SAC</th>
                                <th className="px-2 py-2 text-right font-medium">Qty</th>
                                <th className="px-2 py-2 text-right font-medium">Rate</th>
                                <th className="px-2 py-2 text-right font-medium">Taxable</th>
                                {tax && <th className="px-2 py-2 text-right font-medium">{inter ? 'IGST' : 'CGST + SGST'}</th>}
                                <th className="px-2 py-2 text-right font-medium">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            {invoice.items.map((l, i) => {
                                const lineTax = Number(l.cgst_amount) + Number(l.sgst_amount) + Number(l.igst_amount);
                                return (
                                    <tr key={l.id} className="border-b align-top">
                                        <td className="px-2 py-2 text-neutral-500">{i + 1}</td>
                                        <td className="px-2 py-2">
                                            <div className="font-medium">{l.name}</div>
                                            {l.description && <div className="text-xs whitespace-pre-line text-neutral-500">{l.description}</div>}
                                            {Number(l.discount_percent) > 0 && (
                                                <div className="text-xs text-neutral-500">Discount {formatPercent(l.discount_percent)}</div>
                                            )}
                                        </td>
                                        <td className="px-2 py-2 font-mono text-xs">{l.hsn_sac ?? '—'}</td>
                                        <td className="px-2 py-2 text-right tabular-nums">
                                            {Number(l.quantity)} {l.unit && <span className="text-xs text-neutral-500">{l.unit}</span>}
                                        </td>
                                        <td className="px-2 py-2 text-right tabular-nums">{formatMoney(l.rate)}</td>
                                        <td className="px-2 py-2 text-right tabular-nums">{formatMoney(l.taxable_amount)}</td>
                                        {tax && (
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {l.tax_preference === 'taxable' ? (
                                                    <>
                                                        {formatMoney(lineTax)}
                                                        <div className="text-xs text-neutral-500">{formatPercent(l.tax_rate)}</div>
                                                    </>
                                                ) : (
                                                    <span className="text-xs text-neutral-500">{l.tax_preference.replace('_', ' ')}</span>
                                                )}
                                            </td>
                                        )}
                                        <td className="px-2 py-2 text-right font-medium tabular-nums">
                                            {formatMoney(Number(l.taxable_amount) + lineTax)}
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>

                    <div className="mt-4 flex flex-col justify-between gap-6 sm:flex-row">
                        <div className="max-w-md space-y-3">
                            <div>
                                <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Total in words</div>
                                <div className="font-medium">{amountInWords}</div>
                            </div>
                            {invoice.customer_notes && (
                                <div>
                                    <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Notes</div>
                                    <div className="whitespace-pre-line">{invoice.customer_notes}</div>
                                </div>
                            )}
                            {invoice.terms && (
                                <div>
                                    <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Terms & conditions</div>
                                    <div className="text-xs whitespace-pre-line text-neutral-600 dark:text-neutral-400">{invoice.terms}</div>
                                </div>
                            )}
                        </div>
                        <div className="w-full space-y-1 sm:w-72">
                            <Row label="Sub total" value={invoice.subtotal} />
                            {tax &&
                                (inter ? (
                                    <Row label="IGST" value={invoice.igst_total} />
                                ) : (
                                    <>
                                        <Row label="CGST" value={invoice.cgst_total} />
                                        <Row label="SGST" value={invoice.sgst_total} />
                                    </>
                                ))}
                            {Number(invoice.round_off) !== 0 && <Row label="Round off" value={invoice.round_off} />}
                            <div className="flex justify-between border-t pt-2 text-base font-semibold">
                                <span>Total</span>
                                <span className="tabular-nums">{formatMoney(invoice.total)}</span>
                            </div>
                            {Number(invoice.amount_paid) > 0 && (
                                <>
                                    <Row label="Payments received" value={`-${invoice.amount_paid}`} />
                                    <div className="flex justify-between border-t pt-2 font-semibold">
                                        <span>Balance due</span>
                                        <span className="tabular-nums">{formatMoney(invoice.balance_due)}</span>
                                    </div>
                                </>
                            )}
                        </div>
                    </div>
                </div>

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
            </div>

            {sending && <SendDialog invoiceId={invoice.id} defaults={email} onClose={() => setSending(false)} />}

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

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between">
            <span className="text-neutral-500">{label}</span>
            <span className="tabular-nums">{formatMoney(value)}</span>
        </div>
    );
}

function SendDialog({ invoiceId, defaults, onClose }: { invoiceId: number; defaults: Props['email']; onClose: () => void }) {
    const { data, setData, post, errors, processing } = useForm({ to: defaults.to, cc: '', subject: defaults.subject, message: defaults.message });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('invoices.send', invoiceId), { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <DialogTitle>Email invoice</DialogTitle>
                <DialogDescription>The invoice PDF is attached. A draft invoice is marked as sent.</DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="mail-to">To</Label>
                            <Input id="mail-to" type="email" value={data.to} onChange={(e) => setData('to', e.target.value)} required />
                            <InputError message={errors.to} />
                        </div>
                        <div className="grid content-start gap-1.5">
                            <Label htmlFor="mail-cc">Cc</Label>
                            <Input id="mail-cc" type="email" value={data.cc} onChange={(e) => setData('cc', e.target.value)} />
                            <InputError message={errors.cc} />
                        </div>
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
