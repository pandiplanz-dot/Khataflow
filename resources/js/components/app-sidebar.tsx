import { CompanySwitcher } from '@/components/company-switcher';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Building2, CalendarClock, LayoutGrid, Package, Percent, Ruler, ShieldCheck, Store, UserRound, Users } from 'lucide-react';

const mainNavItems: NavItem[] = [
    { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
    { title: 'Items', url: '/items', icon: Package, permission: 'items.view' },
];

const salesNavItems: NavItem[] = [{ title: 'Customers', url: '/customers', icon: UserRound, permission: 'customers.view' }];

const purchasesNavItems: NavItem[] = [{ title: 'Vendors', url: '/vendors', icon: Store, permission: 'vendors.view' }];

const organizationNavItems: NavItem[] = [
    { title: 'Company', url: '/organization/company', icon: Building2, permission: 'company.manage' },
    { title: 'Users', url: '/organization/users', icon: Users, permission: 'users.view' },
    { title: 'Roles & permissions', url: '/organization/roles', icon: ShieldCheck, permission: 'roles.view' },
    { title: 'Payment terms', url: '/organization/payment-terms', icon: CalendarClock, permission: 'company.manage' },
    { title: 'Taxes', url: '/organization/tax-rates', icon: Percent, permission: 'company.manage' },
    { title: 'Units', url: '/organization/units', icon: Ruler, permission: 'company.manage' },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <CompanySwitcher />
            </SidebarHeader>

            <SidebarContent className="gap-4">
                <NavMain items={mainNavItems} label="Overview" />
                <NavMain items={salesNavItems} label="Sales" />
                <NavMain items={purchasesNavItems} label="Purchases" />
                <NavMain items={organizationNavItems} label="Organization" />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
