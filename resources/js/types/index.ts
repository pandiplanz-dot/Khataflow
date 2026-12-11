import { LucideIcon } from 'lucide-react';

export interface CompanySummary {
    id: number;
    name: string;
    logo_url?: string | null;
    gstin?: string | null;
    state_id?: number;
}

/** Laravel paginator as serialised by ->paginate(). */
export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: { url: string | null; label: string; active: boolean }[];
}

export interface PaymentTerm {
    id: number;
    name: string;
    days: number;
}

export interface GstTreatment {
    label: string;
    gstin: boolean;
    place_of_supply: boolean;
}

export type ContactKind = 'customer' | 'vendor';

export interface Auth {
    user: User;
    company: CompanySummary | null;
    companies: { id: number; name: string }[];
    permissions: string[];
    role: string | null;
}

export interface Flash {
    success: string | null;
    error: string | null;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    permission?: string;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    flash: Flash;
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

export interface State {
    id: number;
    name: string;
    gst_code: string;
}

export interface Company {
    id: number;
    name: string;
    legal_name: string | null;
    gstin: string | null;
    pan: string | null;
    email: string | null;
    phone: string | null;
    website: string | null;
    address_line1: string;
    address_line2: string | null;
    city: string;
    state_id: number;
    pincode: string;
    country: string;
    logo_url: string | null;
    currency: string;
    fy_start_month: number;
}

export interface Role {
    id: number;
    name: string;
}
