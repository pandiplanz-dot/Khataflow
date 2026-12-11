const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', minimumFractionDigits: 2 });

/** ₹1,23,456.00 (Indian digit grouping). Empty for null/blank values. */
export function formatMoney(value: string | number | null | undefined): string {
    if (value === null || value === undefined || value === '') return '';
    return inr.format(Number(value));
}

/** 18 → "18%", 0.25 → "0.25%", 2.5 → "2.5%". */
export function formatPercent(value: string | number): string {
    return `${Number(value).toString()}%`;
}

/** Keep only digits and one decimal point, at most two decimals. For price inputs. */
export function cleanAmount(value: string): string {
    const clean = value.replace(/[^\d.]/g, '').replace(/(\..*)\./g, '$1');
    const [whole, decimals] = clean.split('.');
    return decimals === undefined ? whole : `${whole}.${decimals.slice(0, 2)}`;
}
