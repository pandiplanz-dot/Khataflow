import Heading from '@/components/heading';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Scale, TrendingUp, Wallet } from 'lucide-react';

const REPORTS: { route: string; params?: string; title: string; description: string; icon: typeof Scale }[] = [
    {
        route: 'reports.profit-and-loss',
        title: 'Profit & Loss',
        description: 'Income and expenses for a period, and what is left as profit.',
        icon: TrendingUp,
    },
    { route: 'reports.balance-sheet', title: 'Balance Sheet', description: 'What the business owns and owes on a date.', icon: Wallet },
    {
        route: 'reports.trial-balance',
        title: 'Trial Balance',
        description: 'Every account’s debit or credit balance; the two columns must be equal.',
        icon: Scale,
    },
];

export default function ReportsIndex() {
    return (
        <AppLayout breadcrumbs={[{ title: 'Reports', href: route('reports.index') }]}>
            <Head title="Reports" />
            <div className="space-y-6 px-4 py-6">
                <Heading title="Reports" description="Built from the ledger, so they always match your invoices, bills, payments and journals." />
                <div className="grid max-w-4xl gap-3 sm:grid-cols-2">
                    {REPORTS.map((r) => (
                        <Link
                            key={r.route}
                            href={route(r.route)}
                            className="hover:bg-muted/40 flex items-start gap-3 rounded-lg border p-4 transition-colors"
                        >
                            <r.icon className="text-muted-foreground mt-0.5 size-5 shrink-0" />
                            <div className="flex-1">
                                <div className="font-medium">{r.title}</div>
                                <div className="text-muted-foreground text-sm">{r.description}</div>
                            </div>
                            <ChevronRight className="text-muted-foreground size-4 self-center" />
                        </Link>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
