import { formatWhen } from '@/components/activity-list';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { router } from '@inertiajs/react';
import { Check, Copy, ExternalLink, Globe, RefreshCw } from 'lucide-react';
import { useState } from 'react';

export interface PortalInfo {
    url: string | null;
    enabled_at: string | null;
    last_viewed_at: string | null;
}

/** Staff controls for a customer's private portal link. */
export function PortalCard({ contactId, portal }: { contactId: number; portal: PortalInfo }) {
    const [copied, setCopied] = useState(false);
    const on = (action: 'store' | 'destroy') =>
        action === 'store'
            ? router.post(route('customers.portal.store', contactId), {}, { preserveScroll: true })
            : router.delete(route('customers.portal.destroy', contactId), { preserveScroll: true });

    const copy = async () => {
        if (!portal.url) return;
        await navigator.clipboard.writeText(portal.url);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
    };

    return (
        <section className="max-w-4xl space-y-3 rounded-lg border p-4">
            <div className="flex items-start gap-3">
                <Globe className="text-muted-foreground mt-0.5 size-5" />
                <div className="flex-1">
                    <h3 className="font-medium">Customer portal</h3>
                    <p className="text-muted-foreground text-sm">
                        {portal.url
                            ? 'Anyone with this link can see this customer’s invoices, payments and estimates, download PDFs and accept estimates. It is also added to invoice emails.'
                            : 'Give this customer a private link to see their invoices, payments and estimates, without a login.'}
                    </p>
                </div>
                {!portal.url && (
                    <Button size="sm" onClick={() => on('store')}>
                        Turn on
                    </Button>
                )}
            </div>
            {portal.url && (
                <>
                    <div className="flex flex-wrap gap-2">
                        <Input
                            readOnly
                            value={portal.url}
                            className="min-w-64 flex-1 font-mono text-xs"
                            aria-label="Portal link"
                            onFocus={(e) => e.target.select()}
                        />
                        <Button size="sm" variant="outline" onClick={copy}>
                            {copied ? <Check className="size-4" /> : <Copy className="size-4" />} {copied ? 'Copied' : 'Copy'}
                        </Button>
                        <Button size="sm" variant="outline" asChild>
                            <a href={portal.url} target="_blank" rel="noreferrer">
                                <ExternalLink className="size-4" /> Open
                            </a>
                        </Button>
                    </div>
                    <div className="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                        <span>{portal.last_viewed_at ? `Last opened ${formatWhen(portal.last_viewed_at)}` : 'Not opened yet'}</span>
                        <Button
                            variant="link"
                            size="sm"
                            className="h-auto px-0 text-xs"
                            onClick={() => confirm('Make a new link? The current link will stop working.') && on('store')}
                        >
                            <RefreshCw className="size-3" /> New link
                        </Button>
                        <Button
                            variant="link"
                            size="sm"
                            className="h-auto px-0 text-xs text-red-600"
                            onClick={() => confirm('Turn off the portal? The link will stop working.') && on('destroy')}
                        >
                            Turn off
                        </Button>
                    </div>
                </>
            )}
        </section>
    );
}
