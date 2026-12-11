import HeadingSmall from '@/components/heading-small';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Lock, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Roles & permissions', href: '/organization/roles' }];

interface RoleRow {
    id: number;
    name: string;
    permissions_count: number;
    users_count: number;
    is_locked: boolean;
}

export default function RolesIndex({ roles, totalPermissions }: { roles: RoleRow[]; totalPermissions: number }) {
    const can = useCan();
    const canManage = can('roles.manage');
    const [deleting, setDeleting] = useState<RoleRow | null>(null);

    const confirmDelete = () => {
        if (!deleting) return;
        router.delete(route('roles.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Roles & permissions" />

            <OrganizationLayout wide>
                <div className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <HeadingSmall title="Roles" description="A role is a set of permissions. Each user gets one role in this company." />
                        {canManage && (
                            <Button asChild size="sm">
                                <Link href={route('roles.create')}>
                                    <Plus className="size-4" /> New role
                                </Link>
                            </Button>
                        )}
                    </div>

                    <div className="overflow-hidden rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Role</th>
                                    <th className="px-4 py-3 font-medium">Permissions</th>
                                    <th className="px-4 py-3 font-medium">Users</th>
                                    {canManage && <th className="px-4 py-3" />}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {roles.map((role) => (
                                    <tr key={role.id}>
                                        <td className="px-4 py-3 font-medium">
                                            <span className="flex items-center gap-2">
                                                {role.name}
                                                {role.is_locked && (
                                                    <Badge variant="secondary" className="gap-1">
                                                        <Lock className="size-3" /> Full access
                                                    </Badge>
                                                )}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">
                                            {role.permissions_count} of {totalPermissions}
                                        </td>
                                        <td className="px-4 py-3 text-muted-foreground">{role.users_count}</td>
                                        {canManage && (
                                            <td className="px-4 py-3">
                                                {!role.is_locked && (
                                                    <div className="flex justify-end gap-1">
                                                        <Button variant="ghost" size="icon" asChild>
                                                            <Link href={route('roles.edit', role.id)} aria-label={`Edit ${role.name}`}>
                                                                <Pencil className="size-4" />
                                                            </Link>
                                                        </Button>
                                                        <Button variant="ghost" size="icon" onClick={() => setDeleting(role)} aria-label={`Delete ${role.name}`}>
                                                            <Trash2 className="size-4 text-red-600" />
                                                        </Button>
                                                    </div>
                                                )}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>

                <Dialog open={deleting !== null} onOpenChange={(open) => !open && setDeleting(null)}>
                    <DialogContent>
                        <DialogTitle>Delete the "{deleting?.name}" role?</DialogTitle>
                        <DialogDescription>
                            {deleting?.users_count
                                ? `${deleting.users_count} user(s) have this role. Give them another role first, then delete it.`
                                : 'This cannot be undone.'}
                        </DialogDescription>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button variant="secondary">Cancel</Button>
                            </DialogClose>
                            <Button variant="destructive" onClick={confirmDelete} disabled={Boolean(deleting?.users_count)}>
                                Delete role
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </OrganizationLayout>
        </AppLayout>
    );
}
