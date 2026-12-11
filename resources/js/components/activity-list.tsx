import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';

export interface Activity {
    id: number;
    at: string;
    user: string;
    event: string;
    type: string;
    label: string;
    url: string | null;
    changes: Record<string, [unknown, unknown]>;
    ip?: string | null;
}

const FIELD_LABELS: Record<string, string> = {
    contact_id: 'Customer / vendor',
    place_of_supply_id: 'Place of supply',
    payment_term_id: 'Payment terms',
    payment_mode_id: 'Payment mode',
    tax_rate_id: 'Tax rate',
    hsn_sac: 'HSN/SAC',
    gstin: 'GSTIN',
    igst_total: 'IGST',
    cgst_total: 'CGST',
    sgst_total: 'SGST',
};

export const fieldLabel = (field: string) =>
    FIELD_LABELS[field] ??
    field
        .replace(/_id$/, '')
        .replace(/_/g, ' ')
        .replace(/^./, (c) => c.toUpperCase());

const show = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : String(v));

export function formatWhen(iso: string) {
    return new Date(iso).toLocaleString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

/** One audit entry: who did what, and the field changes underneath. */
export function ActivityEntry({ a, showSubject = true }: { a: Activity; showSubject?: boolean }) {
    const changes = Object.entries(a.changes);

    return (
        <div className="space-y-1.5">
            <div className="text-sm">
                <span className="font-medium">{a.user}</span> <span className="text-muted-foreground">{a.event}</span>
                {showSubject && (
                    <>
                        {' '}
                        <span className="text-muted-foreground">{a.type.toLowerCase()}</span>{' '}
                        {a.url ? (
                            <Link href={a.url} className="font-medium hover:underline">
                                {a.label}
                            </Link>
                        ) : (
                            <span className="font-medium">{a.label}</span>
                        )}
                    </>
                )}
                <span className="text-muted-foreground ml-2 text-xs">{formatWhen(a.at)}</span>
            </div>
            {changes.length > 0 && (
                <ul className="text-muted-foreground space-y-0.5 text-xs">
                    {changes.map(([field, [from, to]]) => (
                        <li key={field} className={cn('break-words')}>
                            <span className="text-foreground">{fieldLabel(field)}</span>:{' '}
                            {from === null ? (
                                show(to)
                            ) : (
                                <>
                                    <span className="line-through">{show(from)}</span> → {show(to)}
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
