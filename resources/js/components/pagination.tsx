import { cn } from '@/lib/utils';
import { type Paginated } from '@/types';
import { Link } from '@inertiajs/react';

/** Page links for a Laravel paginator. Keeps the current query string (search, filters). */
export function Pagination({ page, noun }: { page: Paginated<unknown>; noun: string }) {
    if (page.total === 0) return null;

    return (
        <div className="flex flex-col items-center justify-between gap-3 text-sm sm:flex-row">
            <p className="text-muted-foreground">
                Showing {page.from}–{page.to} of {page.total} {noun}
            </p>
            {page.last_page > 1 && (
                <nav className="flex flex-wrap gap-1" aria-label="Pagination">
                    {page.links.map((link, i) => {
                        const label = link.label.replace('&laquo; Previous', '‹').replace('Next &raquo;', '›');
                        const classes = cn(
                            'flex h-8 min-w-8 items-center justify-center rounded-md border px-2',
                            link.active ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted',
                            !link.url && 'pointer-events-none opacity-40',
                        );

                        return link.url ? (
                            <Link key={i} href={link.url} preserveScroll preserveState className={classes}>
                                {label}
                            </Link>
                        ) : (
                            <span key={i} className={classes}>
                                {label}
                            </span>
                        );
                    })}
                </nav>
            )}
        </div>
    );
}
