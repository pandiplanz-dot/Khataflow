import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

interface PermissionGroup {
    group: string;
    permissions: { name: string; label: string }[];
}

interface Props {
    role: { id: number; name: string; permissions: string[] } | null;
    permissionGroups: PermissionGroup[];
}

export default function RoleForm({ role, permissionGroups }: Props) {
    const isEdit = role !== null;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Roles & permissions', href: '/organization/roles' },
        { title: isEdit ? `Edit ${role.name}` : 'New role', href: '#' },
    ];

    const { data, setData, post, put, errors, processing } = useForm({
        name: role?.name ?? '',
        permissions: role?.permissions ?? ([] as string[]),
    });

    const allNames = permissionGroups.flatMap((g) => g.permissions.map((p) => p.name));
    const has = (name: string) => data.permissions.includes(name);

    const toggle = (names: string[], on: boolean) => {
        const set = new Set(data.permissions);
        names.forEach((n) => (on ? set.add(n) : set.delete(n)));
        setData('permissions', allNames.filter((n) => set.has(n)));
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        if (isEdit) put(route('roles.update', role.id));
        else post(route('roles.store'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEdit ? `Edit ${role.name}` : 'New role'} />

            <OrganizationLayout wide>
                <form onSubmit={submit} className="space-y-6">
                    <HeadingSmall
                        title={isEdit ? `Edit role: ${role.name}` : 'New role'}
                        description="Tick what users with this role are allowed to do."
                    />

                    <div className="grid max-w-sm gap-1.5">
                        <Label htmlFor="name">Role name</Label>
                        <Input id="name" value={data.name} onChange={(e) => setData('name', e.target.value)} placeholder="e.g. Sales Executive" required />
                        <InputError message={errors.name} />
                    </div>

                    <div className="space-y-2">
                        <div className="flex items-center justify-between">
                            <Label>
                                Permissions <span className="font-normal text-muted-foreground">({data.permissions.length} selected)</span>
                            </Label>
                            <div className="flex gap-3 text-xs">
                                <button type="button" className="hover:underline" onClick={() => toggle(allNames, true)}>
                                    Select all
                                </button>
                                <button type="button" className="hover:underline" onClick={() => toggle(allNames, false)}>
                                    Clear
                                </button>
                            </div>
                        </div>
                        <InputError message={errors.permissions} />

                        <div className="grid gap-3 sm:grid-cols-2">
                            {permissionGroups.map((group) => {
                                const names = group.permissions.map((p) => p.name);
                                const selected = names.filter(has).length;
                                const groupState = selected === names.length ? true : selected > 0 ? 'indeterminate' : false;

                                return (
                                    <fieldset key={group.group} className="rounded-lg border p-4">
                                        <legend className="sr-only">{group.group}</legend>
                                        <label className="mb-3 flex cursor-pointer items-center gap-2 border-b pb-3 font-medium">
                                            <Checkbox checked={groupState} onCheckedChange={() => toggle(names, groupState !== true)} />
                                            {group.group}
                                            <span className="ml-auto text-xs font-normal text-muted-foreground">
                                                {selected}/{names.length}
                                            </span>
                                        </label>
                                        <div className="space-y-2">
                                            {group.permissions.map((p) => (
                                                <label key={p.name} className="flex cursor-pointer items-center gap-2 text-sm">
                                                    <Checkbox checked={has(p.name)} onCheckedChange={(v) => toggle([p.name], v === true)} />
                                                    {p.label}
                                                </label>
                                            ))}
                                        </div>
                                    </fieldset>
                                );
                            })}
                        </div>
                    </div>

                    <div className="flex items-center gap-3 border-t pt-6">
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            {isEdit ? 'Save role' : 'Create role'}
                        </Button>
                        <Button variant="ghost" asChild>
                            <Link href={route('roles.index')}>Cancel</Link>
                        </Button>
                    </div>
                </form>
            </OrganizationLayout>
        </AppLayout>
    );
}
