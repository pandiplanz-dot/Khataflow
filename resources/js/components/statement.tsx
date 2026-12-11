import { Button } from '@/components/ui/button';
import { formatMoney } from '@/lib/money';
import { cn } from '@/lib/utils';
import { Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';

/** Building blocks for financial statements (P&L, balance sheet). */

export interface StatementSection {
    label: string;
    type: string;
    accounts: { id: number | null; code: string | null; name: string; balance: string }[];
    total: string;
}

export function StatementCard({ children }: { children: React.ReactNode }) {
    return <div className="max-w-3xl overflow-hidden rounded-lg border text-sm print:max-w-none print:border-0">{children}</div>;
}

export function SectionBlock({ section, negate = false }: { section: StatementSection; negate?: boolean }) {
    return (
        <div className="border-b last:border-b-0">
            <div className="bg-muted/40 px-4 py-2 text-xs font-semibold tracking-wide uppercase">{section.label}</div>
            {section.accounts.length === 0 && <div className="text-muted-foreground px-4 py-2">Nothing yet</div>}
            {section.accounts.map((a, i) => (
                <div key={a.id ?? `x${i}`} className="flex justify-between gap-4 px-4 py-1.5 pl-8">
                    {a.id ? (
                        <Link href={route('accounts.show', a.id)} className="hover:underline">
                            {a.name}
                        </Link>
                    ) : (
                        <span className="italic">{a.name}</span>
                    )}
                    <span className="tabular-nums">{formatMoney(negate ? -Number(a.balance) : a.balance)}</span>
                </div>
            ))}
            <TotalLine label={`Total ${section.label.toLowerCase()}`} value={negate ? String(-Number(section.total)) : section.total} />
        </div>
    );
}

export function TotalLine({ label, value, strong = false, tone }: { label: string; value: string; strong?: boolean; tone?: 'good' | 'bad' }) {
    return (
        <div className={cn('flex justify-between gap-4 px-4 py-2 font-medium', strong && 'border-t-2 text-base font-semibold')}>
            <span>{label}</span>
            <span
                className={cn(
                    'tabular-nums',
                    tone === 'good' && 'text-green-700 dark:text-green-400',
                    tone === 'bad' && 'text-red-700 dark:text-red-400',
                )}
            >
                {formatMoney(value)}
            </span>
        </div>
    );
}

export function PrintButton() {
    return (
        <Button variant="outline" size="sm" onClick={() => window.print()} className="print:hidden">
            <Printer className="size-4" /> Print
        </Button>
    );
}
