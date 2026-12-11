import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';

/**
 * A label, one input and either its error or a hint underneath.
 * The label is linked to the child input through the child's id.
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
    const id = (children as React.ReactElement<{ id?: string }>).props.id;

    return (
        <div className={cn('grid content-start gap-1.5', className)}>
            <Label htmlFor={id}>
                {label}
                {required && <span className="text-red-500"> *</span>}
            </Label>
            {children}
            {error ? <InputError message={error} /> : hint && <p className="text-xs text-muted-foreground">{hint}</p>}
        </div>
    );
}

export function FormSection({ title, description, children }: { title: string; description?: string; children: React.ReactNode }) {
    return (
        <section className="space-y-4">
            <div>
                <h3 className="text-sm font-semibold tracking-wide text-muted-foreground uppercase">{title}</h3>
                {description && <p className="mt-1 text-xs text-muted-foreground">{description}</p>}
            </div>
            {children}
        </section>
    );
}
