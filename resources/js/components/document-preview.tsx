import { formatDate } from '@/lib/invoice-math';
import { formatMoney, formatPercent } from '@/lib/money';

/**
 * On-screen copy of a printed sales document (invoice, estimate or credit note).
 * Mirrors resources/views/pdf/document.blade.php.
 */

export interface PreviewLine {
    id: number;
    name: string;
    description: string | null;
    hsn_sac: string | null;
    unit: string | null;
    quantity: string;
    rate: string;
    discount_percent: string;
    tax_preference: string;
    tax_rate: string;
    taxable_amount: string;
    cgst_amount: string;
    sgst_amount: string;
    igst_amount: string;
}

export interface PreviewDocument {
    is_inter_state: boolean;
    charges_tax: boolean;
    customer_name: string;
    customer_gstin: string | null;
    billing_address: string | null;
    shipping_address: string | null;
    place_of_supply: { name: string; gst_code: string } | null;
    subtotal: string;
    cgst_total: string;
    sgst_total: string;
    igst_total: string;
    round_off: string;
    total: string;
    customer_notes: string | null;
    terms?: string | null;
    items: PreviewLine[];
}

export interface PreviewCompany {
    name: string;
    gstin: string | null;
    address: string[];
    logo_url: string | null;
}

interface Props {
    doc: PreviewDocument;
    company: PreviewCompany;
    title: string;
    number: string;
    subtitles?: string[];
    dates: [string, string][];
    amountInWords: string;
    /** Amounts taken off the total, e.g. payments received; shown with the balance due. */
    deductions?: [string, string][];
    balanceDue?: string;
}

export function DocumentPreview({ doc, company, title, number, subtitles = [], dates, amountInWords, deductions = [], balanceDue }: Props) {
    const inter = doc.is_inter_state;
    const tax = doc.charges_tax;

    return (
        <div className="max-w-5xl overflow-x-auto rounded-lg border bg-white p-6 text-[13px] text-neutral-800 shadow-xs sm:p-8 dark:bg-neutral-950 dark:text-neutral-200">
            <div className="flex flex-col justify-between gap-6 sm:flex-row">
                <div>
                    {company.logo_url && <img src={company.logo_url} alt="" className="mb-2 max-h-14 max-w-40 object-contain" />}
                    <div className="text-base font-semibold">{company.name}</div>
                    {company.address.map((l) => (
                        <div key={l} className="text-neutral-500">
                            {l}
                        </div>
                    ))}
                    {company.gstin && <div className="mt-1">GSTIN {company.gstin}</div>}
                </div>
                <div className="sm:text-right">
                    <div className="text-xl font-bold tracking-wide">{title}</div>
                    <div className="mt-1"># {number}</div>
                    {subtitles.map((s) => (
                        <div key={s} className="text-xs text-neutral-500">
                            {s}
                        </div>
                    ))}
                    <div className="mt-3 grid grid-cols-[auto_auto] justify-start gap-x-4 gap-y-0.5 text-left sm:justify-end">
                        {dates.map(([label, date]) => (
                            <Fragment key={label} label={label} value={formatDate(date)} />
                        ))}
                        <Fragment
                            label="Place of supply"
                            value={doc.place_of_supply ? `${doc.place_of_supply.name} (${doc.place_of_supply.gst_code})` : 'Outside India'}
                        />
                    </div>
                </div>
            </div>

            <div className="mt-6 grid gap-6 sm:grid-cols-2">
                <div>
                    <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Bill to</div>
                    <div className="font-semibold">{doc.customer_name}</div>
                    <div className="whitespace-pre-line text-neutral-600 dark:text-neutral-400">{doc.billing_address}</div>
                    {doc.customer_gstin && <div className="mt-1">GSTIN {doc.customer_gstin}</div>}
                </div>
                <div>
                    <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Ship to</div>
                    <div className="whitespace-pre-line text-neutral-600 dark:text-neutral-400">{doc.shipping_address || doc.billing_address}</div>
                </div>
            </div>

            <table className="mt-6 w-full min-w-[640px] border-collapse">
                <thead>
                    <tr className="border-y bg-neutral-50 text-left text-[11px] tracking-wide text-neutral-500 uppercase dark:bg-neutral-900">
                        <th className="px-2 py-2 font-medium">#</th>
                        <th className="px-2 py-2 font-medium">Item</th>
                        <th className="px-2 py-2 font-medium">HSN/SAC</th>
                        <th className="px-2 py-2 text-right font-medium">Qty</th>
                        <th className="px-2 py-2 text-right font-medium">Rate</th>
                        <th className="px-2 py-2 text-right font-medium">Taxable</th>
                        {tax && <th className="px-2 py-2 text-right font-medium">{inter ? 'IGST' : 'CGST + SGST'}</th>}
                        <th className="px-2 py-2 text-right font-medium">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    {doc.items.map((l, i) => {
                        const lineTax = Number(l.cgst_amount) + Number(l.sgst_amount) + Number(l.igst_amount);
                        return (
                            <tr key={l.id} className="border-b align-top">
                                <td className="px-2 py-2 text-neutral-500">{i + 1}</td>
                                <td className="px-2 py-2">
                                    <div className="font-medium">{l.name}</div>
                                    {l.description && <div className="text-xs whitespace-pre-line text-neutral-500">{l.description}</div>}
                                    {Number(l.discount_percent) > 0 && (
                                        <div className="text-xs text-neutral-500">Discount {formatPercent(l.discount_percent)}</div>
                                    )}
                                </td>
                                <td className="px-2 py-2 font-mono text-xs">{l.hsn_sac ?? '—'}</td>
                                <td className="px-2 py-2 text-right tabular-nums">
                                    {Number(l.quantity)} {l.unit && <span className="text-xs text-neutral-500">{l.unit}</span>}
                                </td>
                                <td className="px-2 py-2 text-right tabular-nums">{formatMoney(l.rate)}</td>
                                <td className="px-2 py-2 text-right tabular-nums">{formatMoney(l.taxable_amount)}</td>
                                {tax && (
                                    <td className="px-2 py-2 text-right tabular-nums">
                                        {l.tax_preference === 'taxable' ? (
                                            <>
                                                {formatMoney(lineTax)}
                                                <div className="text-xs text-neutral-500">{formatPercent(l.tax_rate)}</div>
                                            </>
                                        ) : (
                                            <span className="text-xs text-neutral-500">{l.tax_preference.replace('_', ' ')}</span>
                                        )}
                                    </td>
                                )}
                                <td className="px-2 py-2 text-right font-medium tabular-nums">{formatMoney(Number(l.taxable_amount) + lineTax)}</td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>

            <div className="mt-4 flex flex-col justify-between gap-6 sm:flex-row">
                <div className="max-w-md space-y-3">
                    <div>
                        <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Total in words</div>
                        <div className="font-medium">{amountInWords}</div>
                    </div>
                    {doc.customer_notes && (
                        <div>
                            <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Notes</div>
                            <div className="whitespace-pre-line">{doc.customer_notes}</div>
                        </div>
                    )}
                    {doc.terms && (
                        <div>
                            <div className="text-[11px] font-medium tracking-wide text-neutral-500 uppercase">Terms & conditions</div>
                            <div className="text-xs whitespace-pre-line text-neutral-600 dark:text-neutral-400">{doc.terms}</div>
                        </div>
                    )}
                </div>
                <div className="w-full space-y-1 sm:w-72">
                    <Row label="Sub total" value={doc.subtotal} />
                    {tax &&
                        (inter ? (
                            <Row label="IGST" value={doc.igst_total} />
                        ) : (
                            <>
                                <Row label="CGST" value={doc.cgst_total} />
                                <Row label="SGST" value={doc.sgst_total} />
                            </>
                        ))}
                    {Number(doc.round_off) !== 0 && <Row label="Round off" value={doc.round_off} />}
                    <div className="flex justify-between border-t pt-2 text-base font-semibold">
                        <span>Total</span>
                        <span className="tabular-nums">{formatMoney(doc.total)}</span>
                    </div>
                    {deductions.length > 0 && (
                        <>
                            {deductions.map(([label, amount]) => (
                                <Row key={label} label={label} value={`-${amount}`} />
                            ))}
                            <div className="flex justify-between border-t pt-2 font-semibold">
                                <span>Balance due</span>
                                <span className="tabular-nums">{formatMoney(balanceDue ?? 0)}</span>
                            </div>
                        </>
                    )}
                </div>
            </div>
        </div>
    );
}

function Fragment({ label, value }: { label: string; value: string }) {
    return (
        <>
            <span className="text-neutral-500">{label}</span>
            <span>{value}</span>
        </>
    );
}

function Row({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex justify-between">
            <span className="text-neutral-500">{label}</span>
            <span className="tabular-nums">{formatMoney(value)}</span>
        </div>
    );
}
