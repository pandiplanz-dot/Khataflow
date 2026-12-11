import { cn } from '@/lib/utils';
import * as React from 'react';

/** A native <select> styled like the Input component. Keyboard search works out of the box. */
const NativeSelect = React.forwardRef<HTMLSelectElement, React.ComponentProps<'select'>>(({ className, children, ...props }, ref) => (
    <select
        ref={ref}
        className={cn(
            'border-input bg-background ring-offset-background focus-visible:ring-ring flex h-10 w-full rounded-md border px-3 py-2 text-base focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
            className,
        )}
        {...props}
    >
        {children}
    </select>
));

NativeSelect.displayName = 'NativeSelect';

export { NativeSelect };
