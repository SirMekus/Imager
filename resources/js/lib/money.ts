/**
 * Amounts are integer "nano units": 1/1_000_000_000 of a currency's major
 * unit. This module doesn't assume any currency — callers pass the ISO 4217
 * code stored with the amount (e.g. a generation's `currency`).
 */
export const NANO_SCALE = 9;

/** Fixed so server-side rendering and the browser format identically. */
const LOCALE = 'en-US';

const NANO_PER_UNIT = 10 ** NANO_SCALE;

/**
 * Exact decimal string for a nano-unit amount: 69793750 -> "0.069793750".
 * Integer arithmetic only, so float rounding can never alter the amount
 * (values stay far below 2^53).
 */
export function toDecimalString(nano: number): string {
    const sign = nano < 0 ? '-' : '';
    const abs = Math.abs(Math.trunc(nano));
    const whole = Math.floor(abs / NANO_PER_UNIT);
    const fraction = String(abs % NANO_PER_UNIT).padStart(NANO_SCALE, '0');

    return `${sign}${whole}.${fraction}`;
}

const formatters = new Map<string, Intl.NumberFormat>();

function formatterFor(currency: string): Intl.NumberFormat {
    let formatter = formatters.get(currency);

    if (!formatter) {
        // The currency's own minimum decimals (2 for USD/NGN, 0 for JPY),
        // and enough maximum decimals to never round a nano unit away.
        const { minimumFractionDigits } = new Intl.NumberFormat(LOCALE, {
            style: 'currency',
            currency,
        }).resolvedOptions();

        formatter = new Intl.NumberFormat(LOCALE, {
            style: 'currency',
            currency,
            currencyDisplay: 'narrowSymbol', // ₦ rather than "NGN", like Currency::symbol()
            minimumFractionDigits,
            maximumFractionDigits: NANO_SCALE,
        });
        formatters.set(currency, formatter);
    }

    return formatter;
}

/**
 * Format a nano-unit amount in the given currency, exactly: no rounding,
 * trailing zeros trimmed. formatMoney(69793750, 'USD') -> "$0.06979375".
 */
export function formatMoney(
    nano: number | null | undefined,
    currency: string,
): string {
    if (nano === null || nano === undefined) {
        return '—';
    }

    // Intl formats decimal strings exactly (no conversion to float).
    return formatterFor(currency).format(
        toDecimalString(nano) as Intl.StringNumericLiteral,
    );
}

/** "$0.05 – $0.07", or a single amount when both ends match. */
export function formatMoneyRange(
    min: number,
    max: number,
    currency: string,
): string {
    return min === max
        ? formatMoney(min, currency)
        : `${formatMoney(min, currency)} – ${formatMoney(max, currency)}`;
}
