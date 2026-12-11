import { NativeSelect } from '@/components/native-select';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export interface Period {
    from: string;
    to: string;
    preset: string;
    presets: Record<string, string>;
}

/** Date range picker for period reports: a preset, or custom from/to dates. */
export function PeriodFilter({ period, url }: { period: Period; url: string }) {
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);

    const go = (params: Record<string, string>) => router.get(url, params, { preserveScroll: true, preserveState: false, replace: true });

    return (
        <div className="flex flex-wrap items-end gap-3 print:hidden">
            <div className="grid gap-1.5">
                <Label htmlFor="preset">Period</Label>
                <NativeSelect
                    id="preset"
                    value={period.preset}
                    onChange={(e) => go(e.target.value === 'custom' ? { preset: 'custom', from, to } : { preset: e.target.value })}
                    className="w-48"
                >
                    {Object.entries(period.presets).map(([value, label]) => (
                        <option key={value} value={value}>
                            {label}
                        </option>
                    ))}
                </NativeSelect>
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="from">From</Label>
                <Input id="from" type="date" value={from} max={to} onChange={(e) => setFrom(e.target.value)} className="w-40" />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="to">To</Label>
                <Input id="to" type="date" value={to} min={from} onChange={(e) => setTo(e.target.value)} className="w-40" />
            </div>
            <button
                type="button"
                onClick={() => go({ preset: 'custom', from, to })}
                disabled={!from || !to || (from === period.from && to === period.to)}
                className="bg-primary text-primary-foreground h-9 rounded-md px-3 text-sm font-medium disabled:opacity-50"
            >
                Apply
            </button>
        </div>
    );
}

/** Single "as of" date for point-in-time reports. */
export function AsOfFilter({ asOf, url }: { asOf: string; url: string }) {
    return (
        <div className="grid gap-1.5 print:hidden">
            <Label htmlFor="as_of">As of</Label>
            <Input
                id="as_of"
                type="date"
                value={asOf}
                onChange={(e) => e.target.value && router.get(url, { as_of: e.target.value }, { preserveScroll: true, replace: true })}
                className="w-44"
            />
        </div>
    );
}
