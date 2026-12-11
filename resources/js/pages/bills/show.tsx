import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney, formatPercent } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { IndianRupee, Paperclip, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';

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

interface Bill {
    id: number;
    bill_number: string;
    reference: string | null;
    bill_date: string;
    due_date: string;
    status: string;
    display_status: string;
    is_inter_state: boolean;
    charges_tax: boolean;
    vendor_name: string;
    vendor_gstin: string | null;
    billing_address: string | null;
    source_of_supply: { name: string; gst_code: string } | null;
    subtotal: string;
    cgst_total: string;
    sgst_total: string;
    igst_total: string;
    round_off: string;
    total: string;
    amount_paid: string;
    balance_due: string;
    notes: string | null;
    attachment_name: string | null;
    has_attachment: boolean;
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

export default function BillShow({ bill, payments, canEdit }: { bill: Bill; payments: PaymentRow[]; canEdit: boolean }) {
    const can = useCan();
    const [confirmDelete, setConfirmDelete] = useState(false);
    const unpaid = ['open', 'partially_paid'].includes(bill.status);
    const inter = bill.is_inter_state;
    const tax = bill.charges_tax;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Bills', href: route('bills.index') },
                { title: bill.bill_number, href: route('bills.show', bill.id) },
            ]}
        >
            <Head title={`Bill ${bill.bill_number}`} />

            <div className="space-y-6 px-4 py-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-xl font-semibold tracking-tight">Bill {bill.bill_number}</h1>
                            <InvoiceStatusBadge status={bill.display_status} />
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {bill.vendor_name} · {formatMoney(bill.total)}
                            {Number(bill.balance_due) > 0 && ` · ${formatMoney(bill.balance_due)} due ${formatDate(bill.due_date)}`}
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {canEdit && can('bills.edit') && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('bills.edit', bill.id)}>
                                    <Pencil className="size-4" /> Edit
                                </Link>
                            </Button>
                        )}
                        {bill.has_attachment && (
                            <Button variant="outline" size="sm" asChild>
                                <a href={route('bills.attachment', bill.id)} target="_blank" rel="noreferrer">
                                    <Paperclip className="size-4" /> Vendor’s invoice
                                </a>
                            </Button>
                        )}
                        {canEdit && can('bills.delete') && (
                            <Button variant="outline" size="sm" onClick={() => setConfirmDelete(true)}>
                                <Trash2 className="size-4" /> Delete
                            </Button>
                        )}
                        {unpaid && can('vendor_payments.create') && (
                            <Button size="sm" asChild>
                                <Link href={route('vendor-payments.create', { bill: bill.id })}>
                                    <IndianRupee className="size-4" /> Record payment
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <div className="max-w-5xl overflow-x-auto rounded-lg border p-6 text-sm sm:p-8">
                    <div className="grid gap-6 sm:grid-cols-3">
                        <div className="sm:col-span-2">
                            <div className="text-muted-foreground text-xs font-medium tracking-wide uppercase">Vendor</div>
                            <div className="font-semibold">{bill.vendor_name}</div>
                            <div className="text-muted-foreground whitespace-pre-line">{bill.billing_address}</div>
                            {bill.vendor_gstin && <div className="mt-1">GSTIN {bill.vendor_gstin}</div>}
                        </div>
                        <dl className="grid grid-cols-[auto_1fr] content-start gap-x-4 gap-y-1">
                            <dt className="text-muted-foreground">Bill date</dt>
                            <dd>{formatDate(bill.bill_date)}</dd>
                            <dt className="text-muted-foreground">Due date</dt>
                            <dd>{formatDate(bill.due_date)}</dd>
                            {bill.reference && (
                                <>
                                    <dt className="text-muted-foreground">Reference</dt>
                                    <dd>{bill.reference}</dd>
                                </>
                            )}
                            <dt className="text-muted-foreground">Supplied from</dt>
                            <dd>{bill.source_of_supply ? `${bill.source_of_supply.name} (${bill.source_of_supply.gst_code})` : 'Outside India'}</dd>
                        </dl>
                    </div>

                    <table className="mt-6 w-full min-w-[640px] border-collapse">
                        <thead>
                            <tr className="bg-muted/50 text-muted-foreground border-y text-left text-xs tracking-wide uppercase">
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
                            {bill.items.map((l, i) => {
                                const lineTax = Number(l.cgst_amount) + Number(l.sgst_amount) + Number(l.igst_amount);
                                return (
                                    <tr key={l.id} className="border-b align-top">
                                        <td className="text-muted-foreground px-2 py-2">{i + 1}</td>
                                        <td className="px-2 py-2">
                                            <div className="font-medium">{l.name}</div>
                                            {l.description && (
                                                <div className="text-muted-foreground text-xs whitespace-pre-line">{l.description}</div>
                                            )}
                                            {Number(l.discount_percent) > 0 && (
                                                <div className="text-muted-foreground text-xs">Discount {formatPercent(l.discount_percent)}</div>
                                            )}
                                        </td>
                                        <td className="px-2 py-2 font-mono text-xs">{l.hsn_sac ?? '—'}</td>
                                        <td className="px-2 py-2 text-right tabular-nums">
                                            {Number(l.quantity)} {l.unit && <span className="text-muted-foreground text-xs">{l.unit}</span>}
                                        </td>
                                        <td className="px-2 py-2 text-right tabular-nums">{formatMoney(l.rate)}</td>
                                        <td className="px-2 py-2 text-right tabular-nums">{formatMoney(l.taxable_amount)}</td>
                                        {tax && (
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {l.tax_preference === 'taxable' ? (
                                                    <>
                                                        {formatMoney(lineTax)}
                                                        <div className="text-muted-foreground text-xs">{formatPercent(l.tax_rate)}</div>
                                                    </>
                                                ) : (
                                                    <span className="text-muted-foreground text-xs">{l.tax_preference.replace('_', ' ')}</span>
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
                        <div className="max-w-md">
                            {bill.notes && (
                                <>
                                    <div className="text-muted-foreground text-xs font-medium tracking-wide uppercase">Notes</div>
                                    <div className="whitespace-pre-line">{bill.notes}</div>
                                </>
                            )}
                        </div>
                        <div className="w-full space-y-1 sm:w-72">
                            <Row label="Sub total" value={bill.subtotal} />
                            {tax &&
                                (inter ? (
                                    <Row label="IGST" value={bill.igst_total} />
                                ) : (
                                    <>
                                        <Row label="CGST" value={bill.cgst_total} />
                                        <Row label="SGST" value={bill.sgst_total} />
                                    </>
                                ))}
                            {Number(bill.round_off) !== 0 && <Row label="Round off" value={bill.round_off} />}
                            <div className="flex justify-between border-t pt-2 text-base font-semibold">
                                <span>Total</span>
                                <span className="tabular-nums">{formatMoney(bill.total)}</span>
                            </div>
                            {Number(bill.amount_paid) > 0 && (
                                <>
                                    <Row label="Payments made" value={`-${bill.amount_paid}`} />
                                    <div className="flex justify-between border-t pt-2 font-semibold">
                                        <span>Balance due</span>
                                        <span className="tabular-nums">{formatMoney(bill.balance_due)}</span>
                                    </div>
                                </>
                            )}
                        </div>
                    </div>
                </div>

                {payments.length > 0 && (
                    <div className="max-w-5xl space-y-3">
                        <h2 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">Payments made</h2>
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

            <Dialog open={confirmDelete} onOpenChange={setConfirmDelete}>
                <DialogContent>
                    <DialogTitle>Delete bill {bill.bill_number}?</DialogTitle>
                    <DialogDescription>The bill and its attachment are removed permanently. This cannot be undone.</DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            onClick={() => router.delete(route('bills.destroy', bill.id), { onFinish: () => setConfirmDelete(false) })}
                        >
                            Delete bill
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
            <span className="text-muted-foreground">{label}</span>
            <span className="tabular-nums">{formatMoney(value)}</span>
        </div>
    );
}
