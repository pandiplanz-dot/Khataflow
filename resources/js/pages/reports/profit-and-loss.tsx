import { type Period, PeriodFilter } from '@/components/report-filters';
import { PrintButton, SectionBlock, StatementCard, type StatementSection, TotalLine } from '@/components/statement';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/invoice-math';
import { type SharedData } from '@/types';
import { Head, usePage } from '@inertiajs/react';

interface Props {
    report: { sections: Record<string, StatementSection>; grossProfit: string; operatingProfit: string; netProfit: string };
    period: Period;
}

export default function ProfitAndLoss({ report, period }: Props) {
    const { auth } = usePage<SharedData>().props;
    const s = report.sections;
    const net = Number(report.netProfit);
    const empty = Object.keys(s).length === 0;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Reports', href: route('reports.index') },
                { title: 'Profit & Loss', href: route('reports.profit-and-loss') },
            ]}
        >
            <Head title="Profit & Loss" />
            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight">Profit & Loss</h1>
                        <p className="text-muted-foreground text-sm">
                            {auth.company?.name} · {formatDate(period.from)} to {formatDate(period.to)}
                        </p>
                    </div>
                    <PrintButton />
                </div>

                <PeriodFilter period={period} url={route('reports.profit-and-loss')} />

                <StatementCard>
                    {empty && <div className="text-muted-foreground px-4 py-8 text-center">No income or expenses in this period.</div>}
                    {s.income && <SectionBlock section={s.income} />}
                    {s.cost_of_sales && <SectionBlock section={s.cost_of_sales} />}
                    {!empty && <TotalLine label="Gross profit" value={report.grossProfit} />}
                    {s.expense && <SectionBlock section={s.expense} />}
                    {s.other_income && <SectionBlock section={s.other_income} />}
                    {s.other_expense && <SectionBlock section={s.other_expense} />}
                    <TotalLine
                        label={net < 0 ? 'Net loss' : 'Net profit'}
                        value={report.netProfit}
                        strong
                        tone={net < 0 ? 'bad' : net > 0 ? 'good' : undefined}
                    />
                </StatementCard>
            </div>
        </AppLayout>
    );
}
