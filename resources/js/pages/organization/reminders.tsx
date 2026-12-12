import { FormField } from '@/components/form-field';
import HeadingSmall from '@/components/heading-small';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import OrganizationLayout from '@/layouts/organization-layout';
import { cn } from '@/lib/utils';
import { Head, router, useForm } from '@inertiajs/react';
import { Info, Pencil, Plus, Trash2 } from 'lucide-react';
import { FormEventHandler, useState } from 'react';

interface Rule {
    id: number;
    days: number;
    subject: string;
    body: string;
    is_active: boolean;
    label: string;
    sent_count: number;
}

type Editing = Rule | 'new' | null;

export default function Reminders({ rules, placeholders }: { rules: Rule[]; placeholders: Record<string, string> }) {
    const [editing, setEditing] = useState<Editing>(null);
    const anyOn = rules.some((r) => r.is_active);

    return (
        <AppLayout breadcrumbs={[{ title: 'Payment reminders', href: route('reminders.index') }]}>
            <Head title="Payment reminders" />
            <OrganizationLayout wide>
                <div className="space-y-6">
                    <div className="flex items-start justify-between gap-4">
                        <HeadingSmall
                            title="Payment reminders"
                            description="Emails sent automatically to customers with unpaid invoices, with the invoice PDF attached."
                        />
                        <Button size="sm" onClick={() => setEditing('new')}>
                            <Plus className="size-4" /> Add reminder
                        </Button>
                    </div>

                    <p className="text-muted-foreground flex max-w-3xl items-start gap-2 text-sm">
                        <Info className="mt-0.5 size-4 shrink-0" />
                        {anyOn
                            ? 'Reminders go out each morning. Each one is sent once per invoice, only to customers with an email address, and stops when the invoice is paid.'
                            : 'All reminders are off. Turn on the ones you want; nothing is emailed until you do.'}
                    </p>

                    <ul className="divide-y rounded-lg border">
                        {rules.map((r) => (
                            <li key={r.id} className="flex items-start gap-4 px-4 py-3">
                                <Checkbox
                                    id={`rule-${r.id}`}
                                    className="mt-1"
                                    checked={r.is_active}
                                    onCheckedChange={(checked) =>
                                        router.put(route('reminders.update', r.id), { is_active: checked === true }, { preserveScroll: true })
                                    }
                                    aria-label={`${r.is_active ? 'Turn off' : 'Turn on'} ${r.label}`}
                                />
                                <div className="min-w-0 flex-1">
                                    <label htmlFor={`rule-${r.id}`} className={cn('font-medium', !r.is_active && 'text-muted-foreground')}>
                                        {r.label}
                                    </label>
                                    <div className="text-muted-foreground truncate text-sm">{r.subject}</div>
                                    {r.sent_count > 0 && (
                                        <div className="text-muted-foreground text-xs">
                                            Sent {r.sent_count === 1 ? 'once' : `${r.sent_count} times`}
                                        </div>
                                    )}
                                </div>
                                <div className="flex gap-1">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        onClick={() => setEditing(r)}
                                        aria-label={`Edit ${r.label}`}
                                    >
                                        <Pencil className="size-4" />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        className="size-8"
                                        aria-label={`Delete ${r.label}`}
                                        onClick={() =>
                                            confirm(`Delete the reminder “${r.label}”?`) &&
                                            router.delete(route('reminders.destroy', r.id), { preserveScroll: true })
                                        }
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>
                            </li>
                        ))}
                        {rules.length === 0 && (
                            <li className="text-muted-foreground px-4 py-6 text-center text-sm">No reminders. Add one to start.</li>
                        )}
                    </ul>
                </div>
            </OrganizationLayout>
            {editing && <RuleDialog rule={editing === 'new' ? null : editing} placeholders={placeholders} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function RuleDialog({ rule, placeholders, onClose }: { rule: Rule | null; placeholders: Record<string, string>; onClose: () => void }) {
    const { data, setData, post, put, errors, processing } = useForm({
        when: rule ? (rule.days < 0 ? 'before' : rule.days === 0 ? 'on' : 'after') : 'after',
        day_count: rule ? String(Math.abs(rule.days) || '') : '7',
        subject: rule?.subject ?? 'Payment overdue: invoice {invoice_number}',
        body: rule?.body ?? 'Dear {customer_name},\n\nInvoice {invoice_number} for {amount_due} was due on {due_date}.\n\nRegards,\n{company_name}',
        is_active: rule?.is_active ?? true,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (rule) put(route('reminders.update', rule.id), options);
        else post(route('reminders.store'), options);
    };

    const err = errors as Record<string, string>;

    return (
        <Dialog open onOpenChange={(o) => !o && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogTitle>{rule ? 'Edit reminder' : 'Add reminder'}</DialogTitle>
                <DialogDescription>Words in braces are filled in for each invoice.</DialogDescription>
                <form onSubmit={submit} className="space-y-4">
                    <div className="flex flex-wrap items-end gap-2">
                        {data.when !== 'on' && (
                            <FormField label="Days" error={errors.day_count} className="w-24">
                                <Input
                                    id="day_count"
                                    type="number"
                                    min={1}
                                    max={365}
                                    value={data.day_count}
                                    onChange={(e) => setData('day_count', e.target.value)}
                                />
                            </FormField>
                        )}
                        <FormField label="When" error={errors.when || err.days} className="w-56">
                            <NativeSelect id="when" value={data.when} onChange={(e) => setData('when', e.target.value)}>
                                <option value="before">before the due date</option>
                                <option value="on">on the due date</option>
                                <option value="after">after the due date</option>
                            </NativeSelect>
                        </FormField>
                    </div>
                    <FormField label="Subject" required error={errors.subject}>
                        <Input id="subject" value={data.subject} onChange={(e) => setData('subject', e.target.value)} maxLength={200} />
                    </FormField>
                    <FormField label="Message" required error={errors.body}>
                        <Textarea id="body" rows={9} value={data.body} onChange={(e) => setData('body', e.target.value)} />
                    </FormField>
                    <div className="text-muted-foreground flex flex-wrap gap-x-3 gap-y-1 text-xs">
                        {Object.entries(placeholders).map(([tag, label]) => (
                            <button
                                key={tag}
                                type="button"
                                title={`Insert ${label}`}
                                className="hover:text-foreground font-mono"
                                onClick={() => setData('body', `${data.body}${tag}`)}
                            >
                                {tag}
                            </button>
                        ))}
                    </div>
                    <div className="flex items-center gap-2">
                        <Checkbox id="is_active" checked={data.is_active} onCheckedChange={(c) => setData('is_active', c === true)} />
                        <Label htmlFor="is_active">Send this reminder</Label>
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancel
                        </Button>
                        <Button disabled={processing}>{rule ? 'Save' : 'Add reminder'}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
