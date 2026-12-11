import { CompanyForm, companyFormDefaults, type CompanyFormData } from '@/components/company-form';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { type BreadcrumbItem, type Company, type State } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Company', href: '/organization/company' }];

interface Props {
    company: Company;
    states: State[];
    currencies: Record<string, string>;
}

export default function CompanySettings({ company, states, currencies }: Props) {
    const { data, setData, post, errors, processing, isDirty } = useForm<CompanyFormData>(companyFormDefaults(company));

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('company.update'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setData('logo', null);
                setData('remove_logo', false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Company" />

            <OrganizationLayout>
                <form onSubmit={submit} className="space-y-6">
                    <CompanyForm
                        data={data}
                        setData={setData}
                        errors={errors}
                        states={states}
                        currencies={currencies}
                        currentLogoUrl={company.logo_url}
                    />

                    <div className="border-t pt-6">
                        <Button type="submit" disabled={processing || !isDirty}>
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save changes
                        </Button>
                    </div>
                </form>
            </OrganizationLayout>
        </AppLayout>
    );
}
