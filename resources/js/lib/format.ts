import { formatDateInput, parseCzechDateInput } from '@/lib/date-input';
import { getIntlLocale } from '@/i18n';

const currency = {
    style: 'currency',
    currency: 'CZK',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
} as const;
const money = new Intl.NumberFormat('cs-CZ', currency);
const signedMoney = new Intl.NumberFormat('cs-CZ', {
    ...currency,
    signDisplay: 'exceptZero',
});
const numbers = new Map<string, Intl.NumberFormat>();

function numberFormatter(
    minimumFractionDigits: number,
    maximumFractionDigits: number,
    signed = false,
): Intl.NumberFormat {
    const locale = getIntlLocale();
    const key = `${locale}:${minimumFractionDigits}:${maximumFractionDigits}:${signed}`;
    let formatter = numbers.get(key);
    if (!formatter) {
        formatter = new Intl.NumberFormat(locale, {
            minimumFractionDigits,
            maximumFractionDigits,
            signDisplay: signed ? 'exceptZero' : 'auto',
        });
        numbers.set(key, formatter);
    }
    return formatter;
}

export function formatMoney(value: number | string | null | undefined): string {
    if (
        value === null ||
        value === undefined ||
        value === '' ||
        !Number.isFinite(Number(value))
    )
        return '—';
    return money.format(Number(value));
}

export function formatSignedMoney(value: number): string {
    return signedMoney.format(value);
}

export function formatNumber(value: number, fractionDigits = 0): string {
    return numberFormatter(fractionDigits, fractionDigits).format(value);
}

export function formatStockQuantity(value: number): string {
    return numberFormatter(0, 3).format(value);
}

export function formatSignedNumber(value: number): string {
    return numberFormatter(0, 3, true).format(value);
}

/** Render complete dates in Czech notation in every UI language. */
export function formatDate(value: string | Date | null | undefined): string {
    if (value === null || value === undefined || value === '') return '—';
    if (typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value)) {
        const text = formatDateInput(value);
        return parseCzechDateInput(text) === value ? text : '—';
    }
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    const parts = new Intl.DateTimeFormat('cs-CZ', {
        day: 'numeric',
        month: 'numeric',
        year: 'numeric',
        timeZone: 'Europe/Prague',
    }).formatToParts(date);
    const part = (type: string) =>
        parts.find((item) => item.type === type)?.value ?? '';
    return `${part('day')}.${part('month')}.${part('year')}`;
}

/** Render instants in Prague time with a 24-hour clock. */
export function formatDateTime(
    value: string | Date | null | undefined,
): string {
    const dateText = formatDate(value);
    if (dateText === '—' || value === null || value === undefined) return '—';
    return `${dateText} ${new Intl.DateTimeFormat('cs-CZ', {
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
        timeZone: 'Europe/Prague',
    }).format(value instanceof Date ? value : new Date(value))}`;
}

/**
 * Format a year/month pair (e.g. 2026, 6) as a localized month name like
 * "červen 2026". Uses the caller-supplied locale so the rendering matches
 * the active i18n locale instead of the browser default.
 */
export function formatMonth(
    year: number,
    month: number,
    locale: string,
): string {
    return new Intl.DateTimeFormat(locale, {
        year: 'numeric',
        month: 'long',
    }).format(new Date(year, month - 1, 1));
}
