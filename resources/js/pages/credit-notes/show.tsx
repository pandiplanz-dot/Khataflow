import { DocumentPreview, type PreviewCompany, type PreviewDocument } from '@/components/document-preview';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { formatMoney } from '@/lib/money';
import { Head, Link, router } from '@inertiajs/react';
import { Download, FileText, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface CreditNote extends PreviewDocument {
    id: number;
    credit_note_number: string;
    credit_note_date: string;
    invoice: { id: number; invoice_number: string; invoice_date: string };
}

interface Props {
    creditNote: CreditNote;
    reason: string;
    company: PreviewCompany;
    amountInWords: string;
}

export default function CreditNoteShow({ creditNote, reason, company, amountInWords }: Props) {
    const can = useCan();
    const [confirming, setConfirming] = useState(false);
    const invoice = creditNote.invoice;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Credit notes', href: route('credit-notes.index') },
                { title: creditNote.credit_note_number, href: route('credit-notes.show', creditNote.id) },
            ]}
        >
            <Head title={creditNote.credit_note_number} />

            <div className="space-y-6 px-4 py-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">{creditNote.credit_note_number}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {creditNote.customer_name} · {formatMoney(creditNote.total)} · {reason}
                        </p>
                        <p className="mt-2 text-sm">
                            Applied to invoice{' '}
                            <Link href={route('invoices.show', invoice.id)} className="font-medium underline">
                                {invoice.invoice_number}
                            </Link>
                            .
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('credit-notes.pdf', creditNote.id)} target="_blank" rel="noreferrer">
                                <FileText className="size-4" /> PDF
                            </a>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={route('credit-notes.pdf', { credit_note: creditNote.id, download: 1 })}>
                                <Download className="size-4" /> Download
                            </a>
                        </Button>
                        {can('credit_notes.delete') && (
                            <Button variant="outline" size="sm" className="text-red-600" onClick={() => setConfirming(true)}>
                                <Trash2 className="size-4" /> Delete
                            </Button>
                        )}
                    </div>
                </div>

                <DocumentPreview
                    doc={creditNote}
                    company={company}
                    title="CREDIT NOTE"
                    number={creditNote.credit_note_number}
                    subtitles={[`Against invoice ${invoice.invoice_number} dated ${formatDate(invoice.invoice_date)}`, `Reason: ${reason}`]}
                    dates={[['Credit note date', creditNote.credit_note_date]]}
                    amountInWords={amountInWords}
                />
            </div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>Delete {creditNote.credit_note_number}?</DialogTitle>
                    <DialogDescription>
                        {formatMoney(creditNote.total)} is added back to what {creditNote.customer_name} owes on {invoice.invoice_number}. This cannot
                        be undone.
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button variant="destructive" onClick={() => router.delete(route('credit-notes.destroy', creditNote.id))}>
                            Delete credit note
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
