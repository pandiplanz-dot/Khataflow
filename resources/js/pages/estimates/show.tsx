import { DocumentPreview, type PreviewCompany, type PreviewDocument } from '@/components/document-preview';
import { InvoiceStatusBadge } from '@/components/invoice-status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { Check, Download, EllipsisVertical, FileText, Pencil, ReceiptText, Send, X } from 'lucide-react';
import { useState } from 'react';

interface Estimate extends PreviewDocument {
    id: number;
    estimate_number: string;
    reference: string | null;
    estimate_date: string;
    expiry_date: string;
    status: string;
    display_status: string;
    invoice: { id: number; invoice_number: string } | null;
}

interface Props {
    estimate: Estimate;
    company: PreviewCompany;
    amountInWords: string;
    canEdit: boolean;
}

export default function EstimateShow({ estimate, company, amountInWords, canEdit }: Props) {
    const can = useCan();
    const [confirm, setConfirm] = useState<'convert' | 'delete' | null>(null);
    const [busy, setBusy] = useState(false);

    const mark = (status: string) => router.post(route('estimates.status', estimate.id), { status }, { preserveScroll: true });

    const runConfirm = () => {
        setBusy(true);
        const done = { onFinish: () => (setBusy(false), setConfirm(null)) };
        if (confirm === 'convert') router.post(route('estimates.convert', estimate.id), {}, done);
        if (confirm === 'delete') router.delete(route('estimates.destroy', estimate.id), done);
    };

    const canChangeStatus = canEdit && can('estimates.edit');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Estimates', href: route('estimates.index') },
                { title: estimate.estimate_number, href: route('estimates.show', estimate.id) },
            ]}
        >
            <Head title={estimate.estimate_number} />

            <div className="space-y-6 px-4 py-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <div className="flex items-center gap-3">
                            <h1 className="text-xl font-semibold tracking-tight">{estimate.estimate_number}</h1>
                            <InvoiceStatusBadge status={estimate.display_status} />
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {estimate.customer_name} · {formatMoney(estimate.total)} · valid until {formatDate(estimate.expiry_date)}
                        </p>
                        {estimate.invoice && (
                            <p className="mt-2 text-sm">
                                Converted to invoice{' '}
                                <Link href={route('invoices.show', estimate.invoice.id)} className="font-medium underline">
                                    {estimate.invoice.invoice_number}
                                </Link>
                                .
                            </p>
                        )}
                    </div>

                    <div className="flex flex-wrap gap-2">
                        {canChangeStatus && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('estimates.edit', estimate.id)}>
                                    <Pencil className="size-4" /> Edit
                                </Link>
                            </Button>
                        )}
                        {canChangeStatus && estimate.status === 'draft' && (
                            <Button variant="outline" size="sm" onClick={() => mark('sent')}>
                                <Send className="size-4" /> Mark as sent
                            </Button>
                        )}
                        {canChangeStatus && ['draft', 'sent', 'declined'].includes(estimate.status) && (
                            <Button variant="outline" size="sm" onClick={() => mark('accepted')}>
                                <Check className="size-4" /> Mark accepted
                            </Button>
                        )}
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('estimates.pdf', estimate.id)} target="_blank" rel="noreferrer">
                                <FileText className="size-4" /> PDF
                            </a>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('estimates.pdf', { estimate: estimate.id, download: 1 })}>
                                <Download className="size-4" /> Download
                            </a>
                        </Button>
                        {canChangeStatus && can('invoices.create') && (
                            <Button size="sm" onClick={() => setConfirm('convert')}>
                                <ReceiptText className="size-4" /> Convert to invoice
                            </Button>
                        )}
                        {canEdit && ((can('estimates.edit') && ['sent', 'accepted'].includes(estimate.status)) || can('estimates.delete')) && (
                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline" size="icon" className="size-8" aria-label="More actions">
                                        <EllipsisVertical className="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    {can('estimates.edit') && ['sent', 'accepted'].includes(estimate.status) && (
                                        <DropdownMenuItem onSelect={() => mark('declined')}>
                                            <X className="size-4" /> Mark declined
                                        </DropdownMenuItem>
                                    )}
                                    {can('estimates.delete') && (
                                        <DropdownMenuItem className="text-red-600" onSelect={() => setConfirm('delete')}>
                                            Delete estimate
                                        </DropdownMenuItem>
                                    )}
                                </DropdownMenuContent>
                            </DropdownMenu>
                        )}
                    </div>
                </div>

                <DocumentPreview
                    doc={estimate}
                    company={company}
                    title="ESTIMATE"
                    number={estimate.estimate_number}
                    subtitles={estimate.reference ? [`Reference: ${estimate.reference}`] : []}
                    dates={[
                        ['Estimate date', estimate.estimate_date],
                        ['Valid until', estimate.expiry_date],
                    ]}
                    amountInWords={amountInWords}
                />
            </div>

            <Dialog open={confirm !== null} onOpenChange={(o) => !o && setConfirm(null)}>
                <DialogContent>
                    <DialogTitle>
                        {confirm === 'convert' ? `Convert ${estimate.estimate_number} to an invoice?` : `Delete ${estimate.estimate_number}?`}
                    </DialogTitle>
                    <DialogDescription>
                        {confirm === 'convert'
                            ? 'A draft invoice dated today is created with the same customer and items. You can review it before sending. The estimate is then locked.'
                            : 'The estimate is removed permanently. Its number may be skipped in your series.'}
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button variant={confirm === 'delete' ? 'destructive' : 'default'} onClick={runConfirm} disabled={busy}>
                            {confirm === 'convert' ? 'Create draft invoice' : 'Delete estimate'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
