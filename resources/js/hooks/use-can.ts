import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/**
 * Returns a checker for the signed-in user's permissions in the active company.
 * UI only: the server enforces every permission again.
 */
export function useCan() {
    const { auth } = usePage<SharedData>().props;

    return (permission: string) => auth.permissions.includes(permission);
}
