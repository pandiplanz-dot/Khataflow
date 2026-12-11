import { type Activity, ActivityEntry } from '@/components/activity-list';
import HeadingSmall from '@/components/heading-small';
import { NativeSelect } from '@/components/native-select';
import { Pagination } from '@/components/pagination';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { type Paginated } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';

interface Props {
    logs: Paginated<Activity>;
    filters: { type: string; user: number | null; search: string };
    types: Record<string, string>;
    users: { id: number; name: string }[];
}

export default function AuditLog({ logs, filters, types, users }: Props) {
    const [search, setSearch] = useState(filters.search);

    const apply = (query: Partial<Props['filters']>) => {
        const next = { ...filters, ...query };
        router.get(
            route('audit-log.index'),
            { type: next.type || undefined, user: next.user || undefined, search: next.search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    useEffect(() => {
        if (search === filters.search) return;
        const timer = setTimeout(() => apply({ search }), 300);
        return () => clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    return (
        <AppLayout breadcrumbs={[{ title: 'Audit log', href: route('audit-log.index') }]}>
            <Head title="Audit log" />
            <OrganizationLayout wide>
                <div className="space-y-6">
                    <HeadingSmall
                        title="Audit log"
                        description="Every change to documents, contacts and settings: who made it, when, and the old and new values."
                    />

                    <div className="flex flex-wrap gap-2">
                        <div className="relative w-full max-w-xs">
                            <Search className="text-muted-foreground absolute top-2.5 left-2.5 size-4" />
                            <Input
                                className="pl-8"
                                placeholder="Search by number or name"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                aria-label="Search"
                            />
                        </div>
                        <NativeSelect
                            className="w-48"
                            value={filters.type}
                            onChange={(e) => apply({ type: e.target.value })}
                            aria-label="Record type"
                        >
                            <option value="">All records</option>
                            {Object.entries(types).map(([value, label]) => (
                                <option key={value} value={value}>
                                    {label}
                                </option>
                            ))}
                        </NativeSelect>
                        <NativeSelect
                            className="w-44"
                            value={filters.user ?? ''}
                            onChange={(e) => apply({ user: Number(e.target.value) || null })}
                            aria-label="User"
                        >
                            <option value="">All users</option>
                            {users.map((u) => (
                                <option key={u.id} value={u.id}>
                                    {u.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>

                    {logs.data.length === 0 ? (
                        <p className="text-muted-foreground rounded-lg border border-dashed px-4 py-8 text-center text-sm">
                            No changes recorded yet.
                        </p>
                    ) : (
                        <ol className="divide-y rounded-lg border">
                            {logs.data.map((a) => (
                                <li key={a.id} className="px-4 py-3">
                                    <ActivityEntry a={a} />
                                </li>
                            ))}
                        </ol>
                    )}

                    <Pagination page={logs} noun="changes" />
                </div>
            </OrganizationLayout>
        </AppLayout>
    );
}
