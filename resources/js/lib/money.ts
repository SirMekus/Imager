export const NANO_PER_USD = 1_000_000_000;

/**
 * Format integer nanodollars as USD. Generations cost fractions of a cent,
 * so amounts under $1 get four decimals.
 */
export function formatUsd(nano: number | null | undefined): string {
    if (nano === null || nano === undefined) {
        return '—';
    }

    const usd = nano / NANO_PER_USD;
    const decimals = usd === 0 || Math.abs(usd) >= 1 ? 2 : 4;
    const fixed = usd.toFixed(decimals);

    // Never display a non-zero amount as $0.0000.
    if (usd !== 0 && Number(fixed) === 0) {
        return '<$0.0001';
    }

    return `$${fixed}`;
}
