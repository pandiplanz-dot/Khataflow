import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { BarChart3, BookOpenCheck, FileText, Landmark, Receipt, Repeat, ShieldCheck, Users } from 'lucide-react';

const FEATURES = [
    { icon: FileText, title: 'GST invoices', text: 'CGST, SGST or IGST worked out from the place of supply, with PDF and email.' },
    { icon: Receipt, title: 'Bills and expenses', text: 'Record vendor bills with attachments, payments made and expenses by category.' },
    {
        icon: BookOpenCheck,
        title: 'Double-entry books',
        text: 'Every document posts to the ledger automatically. P&L, Balance Sheet and Trial Balance.',
    },
    { icon: BarChart3, title: 'GST reports', text: 'GSTR-1 and GSTR-3B summaries, HSN summary and CSV export for your CA.' },
    { icon: Landmark, title: 'Bank reconciliation', text: 'Import a bank statement CSV and match it against your books.' },
    { icon: Repeat, title: 'Recurring and reminders', text: 'Invoices that create themselves, and polite emails for overdue payments.' },
    { icon: Users, title: 'Customer portal', text: 'A private link where customers see invoices, download PDFs and accept estimates.' },
    { icon: ShieldCheck, title: 'Roles and audit log', text: 'Choose what each user can do, and see who changed what and when.' },
];

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;

    return (
        <>
            <Head title="GST accounting for small businesses" />
            <div className="bg-background text-foreground min-h-screen">
                <header className="mx-auto flex max-w-6xl items-center justify-between px-6 py-5">
                    <Link href={route('home')} className="flex items-center gap-2 text-lg font-semibold">
                        <span className="bg-primary text-primary-foreground flex size-8 items-center justify-center rounded-md text-sm font-bold">
                            K
                        </span>
                        KhataFlow
                    </Link>
                    <nav className="flex items-center gap-2">
                        {auth.user ? (
                            <Button asChild>
                                <Link href={route('dashboard')}>Go to dashboard</Link>
                            </Button>
                        ) : (
                            <>
                                <Button variant="ghost" asChild>
                                    <Link href={route('login')}>Log in</Link>
                                </Button>
                                <Button asChild>
                                    <Link href={route('register')}>Sign up free</Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </header>

                <main>
                    <section className="mx-auto max-w-4xl px-6 pt-16 pb-12 text-center">
                        <h1 className="text-4xl font-semibold tracking-tight text-balance sm:text-5xl">The modern khata for your business</h1>
                        <p className="text-muted-foreground mx-auto mt-4 max-w-2xl text-lg text-balance">
                            GST-ready invoicing, purchases and accounting for small Indian businesses. Send invoices, get paid on time and keep your
                            books ready for your CA.
                        </p>
                        <div className="mt-8 flex flex-wrap justify-center gap-3">
                            {auth.user ? (
                                <Button size="lg" asChild>
                                    <Link href={route('dashboard')}>Go to dashboard</Link>
                                </Button>
                            ) : (
                                <>
                                    <Button size="lg" asChild>
                                        <Link href={route('register')}>Create your account</Link>
                                    </Button>
                                    <Button size="lg" variant="outline" asChild>
                                        <Link href={route('login')}>Log in</Link>
                                    </Button>
                                </>
                            )}
                        </div>
                    </section>

                    <section className="mx-auto grid max-w-6xl gap-4 px-6 pb-20 sm:grid-cols-2 lg:grid-cols-4">
                        {FEATURES.map(({ icon: Icon, title, text }) => (
                            <div key={title} className="bg-card rounded-xl border p-5">
                                <Icon className="text-primary size-6" />
                                <h2 className="mt-3 font-medium">{title}</h2>
                                <p className="text-muted-foreground mt-1 text-sm">{text}</p>
                            </div>
                        ))}
                    </section>
                </main>

                <footer className="text-muted-foreground border-t py-6 text-center text-xs">KhataFlow · Built with Laravel, React and MySQL</footer>
            </div>
        </>
    );
}
