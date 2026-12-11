import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, X } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Shows the server's flash message (success or error) and hides it after a few seconds. */
export function FlashMessage() {
    const { flash } = usePage<SharedData>().props;
    const [visible, setVisible] = useState(false);
    const message = flash.error ?? flash.success;

    useEffect(() => {
        if (!message) return;
        setVisible(true);
        const timer = setTimeout(() => setVisible(false), 5000);
        return () => clearTimeout(timer);
    }, [flash]);

    if (!message || !visible) return null;

    const isError = Boolean(flash.error);
    const Icon = isError ? CircleAlert : CircleCheck;

    return (
        <div
            role="status"
            className={cn(
                'fixed right-4 bottom-4 z-50 flex max-w-sm items-start gap-3 rounded-lg border px-4 py-3 text-sm shadow-lg',
                isError
                    ? 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200'
                    : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200',
            )}
        >
            <Icon className="mt-0.5 size-4 shrink-0" />
            <p className="flex-1">{message}</p>
            <button type="button" onClick={() => setVisible(false)} aria-label="Dismiss" className="opacity-60 hover:opacity-100">
                <X className="size-4" />
            </button>
        </div>
    );
}
