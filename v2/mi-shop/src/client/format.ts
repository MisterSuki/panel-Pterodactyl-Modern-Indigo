/** An amount of cents in the shop's currency, written for the language of the page. */
export function money(cents: number, currency: string, locale: string): string {
    try {
        return new Intl.NumberFormat(locale, { style: 'currency', currency }).format(cents / 100);
    } catch {
        return `${(cents / 100).toFixed(2)} ${currency}`;
    }
}

/** Megabytes written as GB when they are whole gigabytes. */
export function size(mb: number): string {
    if (mb <= 0) return '∞';
    return mb >= 1024 ? `${Math.round((mb / 1024) * 10) / 10} GB` : `${mb} MB`;
}

export function shortDate(iso: string | null, locale: string): string {
    if (!iso) return '—';
    const date = new Date(iso);
    return Number.isNaN(date.getTime()) ? '—' : date.toLocaleDateString(locale, { day: 'numeric', month: 'short', year: 'numeric' });
}

/** The euros typed by a person, as cents (null when it is not a number). */
export function parseCents(value: string): number | null {
    const number = Number(value.replace(',', '.').trim());
    return Number.isFinite(number) ? Math.round(number * 100) : null;
}
