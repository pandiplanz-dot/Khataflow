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
import { formatMoney } from '@/lib/money';
import { type Paginated } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { EllipsisVertical, Package, Plus, Search } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface ItemRow {
    id: number;
    type: 'goods' | 'service';
    name: string;
    sku: string | null;
    hsn_sac: string | null;
    unit: string | null;
    tax_preference: string;
    tax_rate: string | null;
    selling_price: string | null;
    purchase_price: string | null;
    is_active: boolean;
}

interface Filters {
    search: string;
    status: 'active' | 'inactive' | 'all';
    type: 'goods' | 'service' | 'all';
}

interface Props {
    items: Paginated<ItemRow>;
    filters: Filters;
    taxPreferences: Record<string, string>;
}

export default function ItemsIndex({ items, filters, taxPreferences }: Props) {
    const can = useCan();
    const [search, setSearch] = useState(filters.search);
    const [deleting, setDeleting] = useState<ItemRow | null>(null);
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

    const applyFilters = (changes: Partial<Filters>) => {
        const q = { ...filters, ...changes };
        router.get(
            route('items.index'),
            { search: q.search || undefined, status: q.status === 'active' ? undefined : q.status, type: q.type === 'all' ? undefined : q.type },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const confirmDelete = () => {
        if (!deleting) return;
        router.delete(route('items.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) });
    };

    const hasFilters = filters.search !== '' || filters.status !== 'active' || filters.type !== 'all';

    return (
        <AppLayout breadcrumbs={[{ title: 'Items', href: route('items.index') }]}>
            <Head title="Items" />

            <div className="space-y-6 px-4 py-6">
                <div className="flex items-start justify-between gap-4">
                    <Heading title="Items" description="Goods and services you sell or buy, with their HSN/SAC code and GST rate." />
                    {can('items.create') && (
                        <Button asChild>
                            <Link href={route('items.create')}>
                                <Plus className="size-4" /> New item
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex flex-col gap-3 sm:flex-row">
                    <div className="relative flex-1 sm:max-w-sm">
                        <Search className="text-muted-foreground absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search name, SKU or HSN/SAC"
                            className="pl-9"
                            aria-label="Search items"
                        />
                    </div>
                    <NativeSelect
                        className="sm:w-40"
                        value={filters.type}
                        onChange={(e) => applyFilters({ type: e.target.value as Filters['type'] })}
                        aria-label="Type"
                    >
                        <option value="all">All types</option>
                        <option value="goods">Goods</option>
                        <option value="service">Services</option>
                    </NativeSelect>
                    <NativeSelect
                        className="sm:w-40"
                        value={filters.status}
                        onChange={(e) => applyFilters({ status: e.target.value as Filters['status'] })}
                        aria-label="Status"
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="all">All</option>
                    </NativeSelect>
                </div>

                {items.data.length === 0 ? (
                    <div className="flex flex-col items-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <Package className="text-muted-foreground size-8" />
                        <p className="font-medium">{hasFilters ? 'No items match your search' : 'No items yet'}</p>
                        <p className="text-muted-foreground max-w-sm text-sm">
                            {hasFilters
                                ? 'Try a different search or filter.'
                                : 'Add the goods and services you sell so invoices fill in price and tax for you.'}
                        </p>
                        {!hasFilters && can('items.create') && (
                            <Button asChild size="sm" className="mt-2">
                                <Link href={route('items.create')}>
                                    <Plus className="size-4" /> New item
                                </Link>
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="overflow-x-auto rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-muted-foreground text-left text-xs uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Name</th>
                                    <th className="px-4 py-3 font-medium">HSN / SAC</th>
                                    <th className="px-4 py-3 font-medium">Tax</th>
                                    <th className="px-4 py-3 text-right font-medium">Selling price</th>
                                    <th className="hidden px-4 py-3 text-right font-medium lg:table-cell">Cost price</th>
                                    <th className="w-12 px-4 py-3" />
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {items.data.map((i) => (
                                    <tr key={i.id} className={i.is_active ? '' : 'text-muted-foreground'}>
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-2 font-medium">
                                                {can('items.edit') ? (
                                                    <Link href={route('items.edit', i.id)} className="hover:underline">
                                                        {i.name}
                                                    </Link>
                                                ) : (
                                                    i.name
                                                )}
                                                {!i.is_active && <Badge variant="outline">Inactive</Badge>}
                                            </div>
                                            <div className="text-muted-foreground text-xs">
                                                {i.type === 'goods' ? 'Goods' : 'Service'}
                                                {i.sku && ` · SKU ${i.sku}`}
                                                {i.unit && ` · per ${i.unit}`}
                                            </div>
                                        </td>
                                        <td className="px-4 py-3 font-mono text-xs">{i.hsn_sac ?? '—'}</td>
                                        <td className="px-4 py-3">
                                            {i.tax_preference === 'taxable' ? (
                                                (i.tax_rate ?? '—')
                                            ) : (
                                                <span className="text-muted-foreground text-xs">{taxPreferences[i.tax_preference]}</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right tabular-nums">{formatMoney(i.selling_price) || '—'}</td>
                                        <td className="hidden px-4 py-3 text-right tabular-nums lg:table-cell">
                                            {formatMoney(i.purchase_price) || '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {(can('items.edit') || can('items.delete')) && (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" aria-label={`Actions for ${i.name}`}>
                                                            <EllipsisVertical className="size-4" />
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        {can('items.edit') && (
                                                            <>
                                                                <DropdownMenuItem asChild>
                                                                    <Link href={route('items.edit', i.id)}>Edit</Link>
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    onSelect={() =>
                                                                        router.patch(route('items.status', i.id), {}, { preserveScroll: true })
                                                                    }
                                                                >
                                                                    Mark as {i.is_active ? 'inactive' : 'active'}
                                                                </DropdownMenuItem>
                                                            </>
                                                        )}
                                                        {can('items.delete') && (
                                                            <>
                                                                <DropdownMenuSeparator />
                                                                <DropdownMenuItem className="text-red-600" onSelect={() => setDeleting(i)}>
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

                <Pagination page={items} noun="items" />
            </div>

            <Dialog open={deleting !== null} onOpenChange={(open) => !open && setDeleting(null)}>
                <DialogContent>
                    <DialogTitle>Delete {deleting?.name}?</DialogTitle>
                    <DialogDescription>
                        The item will be removed from your lists. If you only want to stop selling it, mark it as inactive instead.
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>
                        <Button variant="destructive" onClick={confirmDelete}>
                            Delete item
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
