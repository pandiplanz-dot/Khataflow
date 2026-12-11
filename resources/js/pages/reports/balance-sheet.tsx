import { AsOfFilter } from '@/components/report-filters';
import { PrintButton, SectionBlock, StatementCard, TotalLine, type StatementSection } from '@/components/statement';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';

interface Props {
    report: {
        sections: Record<string, StatementSection>;
        totalAssets: string;
        totalLiabilities: string;
        totalEquity: string;
        totalLiabilitiesAndEquity: string;
        balanced: boolean;
    };
    asOf: string;
}

export default function BalanceSheet({ report, asOf }: Props) {
    const { auth } = usePage<SharedData>().props;
    const sections = Object.values(report.sections);
    const of = (type: string) => sections.filter((s) => s.type === type);

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Reports', href: route('reports.index') },
                { title: 'Balance Sheet', href: route('reports.balance-sheet') },
            ]}
        >
            <Head title="Balance Sheet" />
            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">Balance Sheet</h1>
                        <p className="text-muted-foreground text-sm">
                            {auth.company?.name} · as of {formatDate(asOf)}
                        </p>
                    </div>
                    <PrintButton />
                </div>

                <AsOfFilter asOf={asOf} url={route('reports.balance-sheet')} />

                {!report.balanced && (
                    <p className="flex items-center gap-2 text-sm text-red-700 dark:text-red-400">
                        <TriangleAlert className="size-4" /> Assets do not equal liabilities plus equity. Run “php artisan khataflow:rebuild-ledger”.
                    </p>
                )}

                <StatementCard>
                    <div className="px-4 pt-3 text-base font-semibold">Assets</div>
                    {of('asset').map((s) => (
                        <SectionBlock key={s.label} section={s} />
                    ))}
                    <TotalLine label="Total assets" value={report.totalAssets} strong />

                    <div className="border-t px-4 pt-3 text-base font-semibold">Liabilities & equity</div>
                    {of('liability').map((s) => (
                        <SectionBlock key={s.label} section={s} />
                    ))}
                    {of('equity').map((s) => (
                        <SectionBlock key={s.label} section={s} />
                    ))}
                    <TotalLine label="Total liabilities & equity" value={report.totalLiabilitiesAndEquity} strong />
                </StatementCard>
            </div>
        </AppLayout>
    );
}
