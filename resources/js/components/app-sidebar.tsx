import { CompanySwitcher } from '@/components/company-switcher';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Building2, LayoutGrid, ShieldCheck, Users } from 'lucide-react';

const mainNavItems: NavItem[] = [{ title: 'Dashboard', url: '/dashboard', icon: LayoutGrid }];

const organizationNavItems: NavItem[] = [
    { title: 'Company', url: '/organization/company', icon: Building2, permission: 'company.manage' },
    { title: 'Users', url: '/organization/users', icon: Users, permission: 'users.view' },
    { title: 'Roles & permissions', url: '/organization/roles', icon: ShieldCheck, permission: 'roles.view' },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <CompanySwitcher />
            </SidebarHeader>

            <SidebarContent className="gap-4">
                <NavMain items={mainNavItems} label="Overview" />
                <NavMain items={organizationNavItems} label="Organization" />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
