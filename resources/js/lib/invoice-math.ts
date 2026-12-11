/**
 * Live preview of invoice GST maths. Mirrors app/Services/InvoiceCalculator.php: works in paise,
 * CGST and SGST are each half the rate (rounded separately), the total optionally rounds to the
 * nearest rupee. The server recalculates on save, so this is display only.
 */
export interface MathLine {
    quantity: string;
    rate: string;
    discount_percent: string;
    /** Total GST % for taxable lines, 0 otherwise. */
    tax_percent: number;
}

export interface LineResult {
    taxable: number;
    cgst: number;
    sgst: number;
    igst: number;
    amount: number;
}

export interface InvoiceTotals {
    lines: LineResult[];
    subtotal: number;
    cgst: number;
    sgst: number;
    igst: number;
    roundOff: number;
    total: number;
}

export function calculateInvoice(lines: MathLine[], interState: boolean, chargesTax: boolean, roundOff: boolean): InvoiceTotals {
    const sum = { subtotal: 0, cgst: 0, sgst: 0, igst: 0 };

    const results = lines.map((line) => {
        const ratePaise = Math.round((Number(line.rate) || 0) * 100);
        const discount = Number(line.discount_percent) || 0;
        const taxable = Math.round(((Number(line.quantity) || 0) * ratePaise * (100 - discount)) / 100);
        const percent = chargesTax ? line.tax_percent : 0;

        let cgst = 0;
        let sgst = 0;
        let igst = 0;
        if (interState) igst = Math.round((taxable * percent) / 100);
        else cgst = sgst = Math.round((taxable * percent) / 200);

        sum.subtotal += taxable;
        sum.cgst += cgst;
        sum.sgst += sgst;
        sum.igst += igst;

        return { taxable: taxable / 100, cgst: cgst / 100, sgst: sgst / 100, igst: igst / 100, amount: (taxable + cgst + sgst + igst) / 100 };
    });

    const before = sum.subtotal + sum.cgst + sum.sgst + sum.igst;
    const total = roundOff ? Math.round(before / 100) * 100 : before;

    return {
        lines: results,
        subtotal: sum.subtotal / 100,
        cgst: sum.cgst / 100,
        sgst: sum.sgst / 100,
        igst: sum.igst / 100,
        roundOff: (total - before) / 100,
        total: total / 100,
    };
}

/** GST inside one expense amount. Mirrors InvoiceCalculator::expense(). */
export function calculateExpense(amount: string, percent: number, includesTax: boolean, interState: boolean) {
    const amountPaise = Math.round((Number(amount) || 0) * 100);
    let taxable = includesTax ? Math.round((amountPaise * 100) / (100 + percent)) : amountPaise;
    let cgst = 0;
    let sgst = 0;
    let igst = 0;

    if (interState) {
        igst = includesTax ? amountPaise - taxable : Math.round((taxable * percent) / 100);
    } else {
        cgst = sgst = Math.round((taxable * percent) / 200);
        if (includesTax) taxable = amountPaise - cgst - sgst;
    }

    return { taxable: taxable / 100, cgst: cgst / 100, sgst: sgst / 100, igst: igst / 100, total: (taxable + cgst + sgst + igst) / 100 };
}

/** "2026-12-11" + 30 days → "2027-01-10", without time-zone surprises. */
export function addDays(date: string, days: number): string {
    const [y, m, d] = date.split('-').map(Number);
    const result = new Date(Date.UTC(y, m - 1, d + days));
    return result.toISOString().slice(0, 10);
}

/** "2026-12-11" → "11 Dec 2026". */
export function formatDate(date: string | null | undefined): string {
    if (!date) return '';
    const [y, m, d] = date.slice(0, 10).split('-').map(Number);
    return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' });
}

/** Today in the browser's time zone as YYYY-MM-DD. */
export function today(): string {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}
