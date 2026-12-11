import Heading from '@/components/heading';
import { NativeSelect } from '@/components/native-select';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import { type ContactKind, type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { EllipsisVertical, Plus, Search, Users } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface ContactRow {
    id: number;
    display_name: string;
    company_name: string | null;
    email: string | null;
    phone: string | null;
    gstin: string | null;
    gst_treatment: string;
    place_of_supply: string | null;
    payment_term: string | null;
    is_active: boolean;
}

interface Props {
    type: ContactKind;
    contacts: Paginated<ContactRow>;
    filters: { search: string; status: 'active' | 'inactive' | 'all' };
    gstTreatments: Record<string, string>;
}

export default function ContactsIndex({ type, contacts, filters, gstTreatments }: Props) {
    const plural = `${type}s`;
    const title = type === 'customer' ? 'Customers' : 'Vendors';
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const [deleting, setDeleting] = useState<ContactRow | null>(null);
    const firstRender = useRef(true);

    // Search as you type, with a short pause so we don't send a request per keystroke.
    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const timer = setTimeout(() => applyFilters({ search }), 300);
        return () => clearTimeout(timer);
    }, [search]);

    const applyFilters = (changes: Partial<Props['filters']>) => {
        const query = { ...filters, ...changes };
        router.get(route(`${plural}.index`), { search: query.search || undefined, status: query.status === 'active' ? undefined : query.status }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const confirmDelete = () => {
        if (!deleting) return;
        router.delete(route(`${plural}.destroy`, deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) });
    };

    const hasFilters = filters.search !== '' || filters.status !== 'active';

    return (
        <AppLayout breadcrumbs={[{ title, href: route(`${plural}.index`) }]}>
            <Head title={title} />

            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title={title}
                        description={type === 'customer' ? 'People and businesses you sell to.' : 'People and businesses you buy from.'}
                    />
                    {can(`${plural}.create`) && (
                        <Button asChild>
                            <Link href={route(`${plural}.create`)}>
                                <Plus className="size-4" /> New {type}
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex flex-col gap-3 sm:flex-row">
                    <div className="relative flex-1 sm:max-w-sm">
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search name, email, phone or GSTIN"
                            className="pl-9"
                            aria-label={`Search ${plural}`}
                        />
                    </div>
                    <NativeSelect
                        className="sm:w-40"
                        value={filters.status}
                        onChange={(e) => applyFilters({ status: e.target.value as Props['filters']['status'] })}
                        aria-label="Status"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="all">All</option>
                    </NativeSelect>
                </div>

                {contacts.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <Users className="size-8 text-muted-foreground" />
                        <p className="font-medium">{hasFilters ? `No ${plural} match your search` : `No ${plural} yet`}</p>
                        <p className="max-w-sm text-sm text-muted-foreground">
                            {hasFilters
                                ? 'Try a different search or status.'
                                : `Add your first ${type} to start ${type === 'customer' ? 'creating invoices' : 'recording bills'}.`}
                        </p>
                        {!hasFilters && can(`${plural}.create`) && (
                            <Button asChild size="sm" className="mt-2">
                                <Link href={route(`${plural}.create`)}>
                                    <Plus className="size-4" /> New {type}
                                </Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Name</th>
                                    <th className="px-4 py-3 font-medium">Contact</th>
                                    <th className="px-4 py-3 font-medium">GSTIN</th>
                                    <th className="hidden px-4 py-3 font-medium lg:table-cell">Place of supply</th>
                                    <th className="hidden px-4 py-3 font-medium lg:table-cell">Terms</th>
                                    <th className="w-12 px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {contacts.data.map((c) => (
                                    <tr key={c.id} className={c.is_active ? '' : 'text-muted-foreground'}>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-2 font-medium">
                                                {can(`${plural}.edit`) ? (
                                                    <Link href={route(`${plural}.edit`, c.id)} className="hover:underline">
                                                        {c.display_name}
                                                    </Link>
                                                ) : (
                                                    c.display_name
                                                )}
                                                {!c.is_active && <Badge variant="outline">Inactive</Badge>}
                                            </div>
                                            {c.company_name && c.company_name !== c.display_name && (
                                                <div className="text-xs text-muted-foreground">{c.company_name}</div>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <div>{c.email ?? '—'}</div>
                                            {c.phone && <div className="text-xs text-muted-foreground">{c.phone}</div>}
                                        </td>
                                        <td className="px-4 py-3">
                                            {c.gstin ? (
                                                <span className="font-mono text-xs">{c.gstin}</span>
                                            ) : (
                                                <span className="text-xs text-muted-foreground">{gstTreatments[c.gst_treatment]}</span>
                                            )}
                                        </td>
                                        <td className="hidden px-4 py-3 lg:table-cell">{c.place_of_supply ?? '—'}</td>
                                        <td className="hidden px-4 py-3 lg:table-cell">{c.payment_term ?? '—'}</td>
                                        <td className="px-4 py-3">
                                            {(can(`${plural}.edit`) || can(`${plural}.delete`)) && (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Actions for ${c.display_name}`}>
                                                            <EllipsisVertical className="size-4" />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        {can(`${plural}.edit`) && (
                                                            <>
                                                                <DropdownMenuItem asChild>
                                                                    <Link href={route(`${plural}.edit`, c.id)}>Edit</Link>
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    onSelect={() =>
                                                                        router.patch(route(`${plural}.status`, c.id), {}, { preserveScroll: true })
                                                                    }
                                                                >
                                                                    Mark as {c.is_active ? 'inactive' : 'active'}
                                                                </DropdownMenuItem>
                                                            </>
                                                        )}
                                                        {can(`${plural}.delete`) && (
                                                            <>
                                                                <DropdownMenuSeparator />
                                                                <DropdownMenuItem className="text-red-600" onSelect={() => setDeleting(c)}>
                                                                    Delete
                                                                </DropdownMenuItem>
                                                            </>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination page={contacts} noun={plural} />
            </div>

            <Dialog open={deleting !== null} onOpenChange={(open) => !open && setDeleting(null)}>
                <DialogContent>
                    <DialogTitle>Delete {deleting?.display_name}?</DialogTitle>
                    <DialogDescription>
                        The {type} will be removed from your lists. If you only want to stop using them, mark them as inactive instead.
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button variant="destructive" onClick={confirmDelete}>
                            Delete {type}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
