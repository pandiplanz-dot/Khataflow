import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { Children, isValidElement } from 'react';

/**
 * A label, the input and either its error or a hint underneath.
 * The label is linked to the first child that has an id (extra children such as a
 * progress bar or a file link may follow it).
 */
export function FormField({
    label,
    error,
    hint,
    required,
    className,
    children,
}: {
    label: string;
    error?: string;
    hint?: React.ReactNode;
    required?: boolean;
    className?: string;
    children: React.ReactNode;
}) {
    const first = Children.toArray(children).find((child) => isValidElement<{ id?: string }>(child) && child.props.id);
    const id = isValidElement<{ id?: string }>(first) ? first.props.id : undefined;

    return (
        <div className={cn('grid content-start gap-1.5', className)}>
            <Label htmlFor={id}>
                {label}
                {required && <span className="text-red-500"> *</span>}
            </Label>
            {children}
            {error ? <InputError message={error} /> : hint && <p className="text-muted-foreground text-xs">{hint}</p>}
        </div>
    );
}

export function FormSection({ title, description, children }: { title: string; description?: string; children: React.ReactNode }) {
    return (
        <section className="space-y-4">
            <div>
                <h3 className="text-muted-foreground text-sm font-semibold tracking-wide uppercase">{title}</h3>
                {description && <p className="text-muted-foreground mt-1 text-xs">{description}</p>}
            </div>
            {children}
        </section>
    );
}
