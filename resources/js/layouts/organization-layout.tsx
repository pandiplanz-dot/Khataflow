import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCan } from '@/hooks/use-can';
import { cn } from '@/lib/utils';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';

const items: NavItem[] = [
    { title: 'Company', url: '/organization/company', permission: 'company.manage' },
    { title: 'Users', url: '/organization/users', permission: 'users.view' },
    // { title: 'Roles & permissions', url: '/organization/roles', permission: 'roles.view' },
    { title: 'Payment terms', url: '/organization/payment-terms', permission: 'company.manage' },
    { title: 'Taxes', url: '/organization/tax-rates', permission: 'company.manage' },
    { title: 'Units', url: '/organization/units', permission: 'company.manage' },
    { title: 'Invoice settings', url: '/organization/invoice-settings', permission: 'company.manage' },
    { title: 'Payment modes', url: '/organization/payment-modes', permission: 'company.manage' },
    { title: 'Expense categories', url: '/organization/expense-categories', permission: 'company.manage' },
    { title: 'Payment reminders', url: '/organization/reminders', permission: 'company.manage' },
    { title: 'Audit log', url: '/organization/audit-log', permission: 'audit.view' },
];

export default function OrganizationLayout({ children, wide = false }: { children: React.ReactNode; wide?: boolean }) {
    const can = useCan();
    const currentPath = window.location.pathname;
    const visible = items.filter((item) => !item.permission || can(item.permission));

    return (
        <div className="px-4 py-6">
            <Heading title="Organization" description="Company details, users, roles and the lists your documents use" />

            <div className="flex flex-col space-y-8 lg:flex-row lg:space-y-0 lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav className="flex flex-col space-y-1">
                        {visible.map((item) => (
                            <Button
                                key={item.url}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', { 'bg-muted': currentPath.startsWith(item.url) })}
                            >
                                <Link href={item.url} prefetch>
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 md:hidden" />

                <div className={cn('flex-1', wide ? 'md:max-w-4xl' : 'md:max-w-2xl')}>{children}</div>
            </div>
        </div>
    );
}
