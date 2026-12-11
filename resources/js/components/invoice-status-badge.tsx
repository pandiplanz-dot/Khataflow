import { cn } from '@/lib/utils';

/** Status pill for every document: invoices, bills, estimates and credit notes. */
const STYLES: Record<string, { label: string; className: string }> = {
    draft: { label: 'Draft', className: 'bg-muted text-muted-foreground' },
    sent: { label: 'Sent', className: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300' },
    partially_paid: { label: 'Partially paid', className: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' },
    paid: { label: 'Paid', className: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300' },
    overdue: { label: 'Overdue', className: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300' },
    void: { label: 'Void', className: 'bg-muted text-muted-foreground line-through' },
    open: { label: 'Open', className: 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300' },
    accepted: { label: 'Accepted', className: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300' },
    declined: { label: 'Declined', className: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300' },
    expired: { label: 'Expired', className: 'bg-muted text-muted-foreground' },
    invoiced: { label: 'Invoiced', className: 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-300' },
    active: { label: 'Active', className: 'bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300' },
    paused: { label: 'Paused', className: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300' },
    stopped: { label: 'Stopped', className: 'bg-muted text-muted-foreground' },
    completed: { label: 'Completed', className: 'bg-muted text-muted-foreground' },
};

export function InvoiceStatusBadge({ status, className }: { status: string; className?: string }) {
    const style = STYLES[status] ?? STYLES.draft;

    return (
        <span className={cn('inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap', style.className, className)}>
            {style.label}
        </span>
    );
}
