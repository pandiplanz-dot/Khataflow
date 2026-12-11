import HeadingSmall from '@/components/heading-small';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useCan } from '@/hooks/use-can';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { type BreadcrumbItem, type Role, type SharedData } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Trash2, UserPlus } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Users', href: '/organization/users' }];

interface Member {
    id: number;
    name: string;
    email: string;
    is_owner: boolean;
    role: Role | null;
    joined_at: string | null;
}

export default function UsersIndex({ members, roles }: { members: Member[]; roles: Role[] }) {
    const { auth } = usePage<SharedData>().props;
    const can = useCan();
    const canManage = can('users.manage');
    const [adding, setAdding] = useState(false);
    const [removing, setRemoving] = useState<Member | null>(null);

    const changeRole = (member: Member, roleId: string) => {
        router.put(route('users.update', member.id), { role_id: roleId }, { preserveScroll: true });
    };

    const confirmRemove = () => {
        if (!removing) return;
        router.delete(route('users.destroy', removing.id), { preserveScroll: true, onFinish: () => setRemoving(null) });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Users" />

            <OrganizationLayout wide>
                <div className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <HeadingSmall title="Users" description={`People who can sign in to ${auth.company?.name ?? 'this company'}.`} />
                        {canManage && (
                            <Button size="sm" onClick={() => setAdding(true)}>
                                <UserPlus className="size-4" /> Add user
                            </Button>
                        )}
                    </div>

                    <div className="overflow-hidden rounded-lg border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">Name</th>
                                    <th className="px-4 py-3 font-medium">Role</th>
                                    {canManage && <th className="px-4 py-3" />}
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {members.map((m) => {
                                    const isSelf = m.id === auth.user.id;
                                    const locked = m.is_owner || isSelf;

                                    return (
                                        <tr key={m.id}>
                                            <td className="px-4 py-3">
                                                <div className="flex items-center gap-2 font-medium">
                                                    {m.name}
                                                    {m.is_owner && <Badge variant="secondary">Owner</Badge>}
                                                    {isSelf && <Badge variant="outline">You</Badge>}
                                                </div>
                                                <div className="text-muted-foreground">{m.email}</div>
                                            </td>
                                            <td className="px-4 py-3">
                                                {canManage && !locked ? (
                                                    <NativeSelect
                                                        aria-label={`Role for ${m.name}`}
                                                        className="h-9 max-w-44"
                                                        value={m.role?.id ?? ''}
                                                        onChange={(e) => changeRole(m, e.target.value)}
                                                    >
                                                        {!m.role && <option value="">No role</option>}
                                                        {roles.map((r) => (
                                                            <option key={r.id} value={r.id}>
                                                                {r.name}
                                                            </option>
                                                        ))}
                                                    </NativeSelect>
                                                ) : (
                                                    <span>{m.role?.name ?? '—'}</span>
                                                )}
                                            </td>
                                            {canManage && (
                                                <td className="px-4 py-3 text-right">
                                                    {!locked && (
                                                        <Button variant="ghost" size="icon" onClick={() => setRemoving(m)} aria-label={`Remove ${m.name}`}>
                                                            <Trash2 className="size-4 text-red-600" />
                                                        </Button>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                </div>

                <AddUserDialog open={adding} onClose={() => setAdding(false)} roles={roles} />

                <Dialog open={removing !== null} onOpenChange={(open) => !open && setRemoving(null)}>
                    <DialogContent>
                        <DialogTitle>Remove {removing?.name}?</DialogTitle>
                        <DialogDescription>
                            They will lose access to {auth.company?.name}. Their KhataFlow account and access to other companies are not affected.
                        </DialogDescription>
                        <DialogFooter>
                            <DialogClose asChild>
                                <Button variant="secondary">Cancel</Button>
                            </DialogClose>
                            <Button variant="destructive" onClick={confirmRemove}>
                                Remove user
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </OrganizationLayout>
        </AppLayout>
    );
}

function AddUserDialog({ open, onClose, roles }: { open: boolean; onClose: () => void; roles: Role[] }) {
    const defaultRole = roles.find((r) => r.name === 'Staff') ?? roles[roles.length - 1];
    const { data, setData, post, errors, processing, reset, clearErrors } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        role_id: defaultRole ? String(defaultRole.id) : '',
    });

    const close = () => {
        reset();
        clearErrors();
        onClose();
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('users.store'), { preserveScroll: true, onSuccess: close });
    };

    return (
        <Dialog open={open} onOpenChange={(o) => !o && close()}>
            <DialogContent>
                <DialogTitle>Add user</DialogTitle>
                <DialogDescription>
                    Create a login for a team member. If they already have a KhataFlow account, just enter their email; name and password are not
                    needed.
                </DialogDescription>

                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-1.5">
                        <Label htmlFor="new-email">Email</Label>
                        <Input id="new-email" type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required />
                        <InputError message={errors.email} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="new-name">Name</Label>
                        <Input id="new-name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                        <InputError message={errors.name} />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1.5">
                            <Label htmlFor="new-password">Password</Label>
                            <Input
                                id="new-password"
                                type="password"
                                autoComplete="new-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                            />
                            <InputError message={errors.password} />
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="new-password-confirm">Confirm password</Label>
                            <Input
                                id="new-password-confirm"
                                type="password"
                                autoComplete="new-password"
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                            />
                        </div>
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="new-role">Role</Label>
                        <NativeSelect id="new-role" value={data.role_id} onChange={(e) => setData('role_id', e.target.value)} required>
                            {roles.map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </NativeSelect>
                        <InputError message={errors.role_id} />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="secondary" onClick={close}>
                            Cancel
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && <LoaderCircle className="size-4 animate-spin" />}
                            Add user
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
