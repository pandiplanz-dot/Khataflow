import { CompanySwitcher } from '@/components/company-switcher';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import {
    Banknote,
    BellRing,
    BookOpen,
    Building2,
    CalendarClock,
    ChartColumn,
    ClipboardList,
    FileMinus,
    FileText,
    History,
    IndianRupee,
    Landmark,
    LayoutGrid,
    NotebookPen,
    Package,
    Percent,
    Receipt,
    ReceiptIndianRupee,
    Repeat,
    Ruler,
    ScrollText,
    ShieldCheck,
    Store,
    Tags,
    UserRound,
    Users,
    Wallet,
} from 'lucide-react';

const mainNavItems: NavItem[] = [
    { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
    { title: 'Items', url: '/items', icon: Package, permission: 'items.view' },
];

const salesNavItems: NavItem[] = [
    { title: 'Customers', url: '/customers', icon: UserRound, permission: 'customers.view' },
    { title: 'Estimates', url: '/estimates', icon: ClipboardList, permission: 'estimates.view' },
    { title: 'Invoices', url: '/invoices', icon: FileText, permission: 'invoices.view' },
    { title: 'Recurring invoices', url: '/recurring-invoices', icon: Repeat, permission: 'invoices.view' },
    { title: 'Payments received', url: '/payments', icon: IndianRupee, permission: 'payments.view' },
    { title: 'Credit notes', url: '/credit-notes', icon: FileMinus, permission: 'credit_notes.view' },
];

const purchasesNavItems: NavItem[] = [
    { title: 'Vendors', url: '/vendors', icon: Store, permission: 'vendors.view' },
    { title: 'Bills', url: '/bills', icon: ScrollText, permission: 'bills.view' },
    { title: 'Payments made', url: '/vendor-payments', icon: Banknote, permission: 'vendor_payments.view' },
    { title: 'Expenses', url: '/expenses', icon: ReceiptIndianRupee, permission: 'expenses.view' },
];

const accountantNavItems: NavItem[] = [
    { title: 'Chart of accounts', url: '/accounts', icon: BookOpen, permission: 'accounts.view' },
    { title: 'Manual journals', url: '/journals', icon: NotebookPen, permission: 'journals.view' },
    { title: 'Banking', url: '/banking', icon: Landmark, permission: 'banking.view' },
    { title: 'Reports', url: '/reports', icon: ChartColumn, permission: 'reports.view' },
];

const organizationNavItems: NavItem[] = [
    { title: 'Company', url: '/organization/company', icon: Building2, permission: 'company.manage' },
    { title: 'Users', url: '/organization/users', icon: Users, permission: 'users.view' },
    // { title: 'Roles & permissions', url: '/organization/roles', icon: ShieldCheck, permission: 'roles.view' },
    { title: 'Payment terms', url: '/organization/payment-terms', icon: CalendarClock, permission: 'company.manage' },
    { title: 'Taxes', url: '/organization/tax-rates', icon: Percent, permission: 'company.manage' },
    { title: 'Units', url: '/organization/units', icon: Ruler, permission: 'company.manage' },
    { title: 'Invoice settings', url: '/organization/invoice-settings', icon: Receipt, permission: 'company.manage' },
    { title: 'Payment modes', url: '/organization/payment-modes', icon: Wallet, permission: 'company.manage' },
    { title: 'Expense categories', url: '/organization/expense-categories', icon: Tags, permission: 'company.manage' },
    { title: 'Payment reminders', url: '/organization/reminders', icon: BellRing, permission: 'company.manage' },
    { title: 'Audit log', url: '/organization/audit-log', icon: History, permission: 'audit.view' },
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
                <NavMain items={accountantNavItems} label="Accountant" />
                <NavMain items={organizationNavItems} label="Organization" />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
