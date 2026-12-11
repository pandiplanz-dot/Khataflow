import AppLogoIcon from '@/components/app-logo-icon';
import { CompanyForm, companyFormDefaults, type CompanyFormData } from '@/components/company-form';
import { Button } from '@/components/ui/button';
import { type State } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

interface Props {
    states: State[];
    currencies: Record<string, string>;
    hasCompany: boolean;
}

export default function CompanySetup({ states, currencies, hasCompany }: Props) {
    const { data, setData, post, errors, processing } = useForm<CompanyFormData>(companyFormDefaults());

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('company.setup.store'), { forceFormData: true });
    };

    return (
        <div className="min-h-svh bg-muted/40 px-4 py-10">
            <Head title={hasCompany ? 'Add company' : 'Set up your company'} />

            <div className="mx-auto max-w-2xl space-y-6">
                <div className="flex flex-col items-center gap-3 text-center">
                    <AppLogoIcon className="size-9 fill-current" />
                    <h1 className="text-2xl font-semibold">{hasCompany ? 'Add another company' : 'Set up your company'}</h1>
                    <p className="max-w-md text-sm text-muted-foreground">
                        These details appear on your invoices and decide how GST is calculated. You can change them later in Company settings.
                    </p>
                </div>

                <form onSubmit={submit} className="space-y-6 rounded-xl border bg-background p-6 shadow-sm sm:p-8">
                    <CompanyForm data={data} setData={setData} errors={errors} states={states} currencies={currencies} />

                    <div className="flex items-center justify-between gap-4 border-t pt-6">
                        {hasCompany ? (
                            <Link href={route('dashboard')} className="text-sm text-muted-foreground hover:underline">
                                Cancel
                            </Link>
                        ) : (
                            <Link href={route('logout')} method="post" as="button" className="text-sm text-muted-foreground hover:underline">
                                Log out
                            </Link>
                        )}
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Create company
                        </Button>
                    </div>
                </form>
            </div>
        </div>
    );
}
