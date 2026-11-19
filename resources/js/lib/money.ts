const NANOS_PER_DOLLAR = 1_000_000_000n;

export function toNanos(decimal: string): bigint {
    const negative = decimal.startsWith('-');
    const [whole, fraction = ''] = (
        negative ? decimal.slice(1) : decimal
    ).split('.');
    const nanos =
        BigInt(whole) * NANOS_PER_DOLLAR +
        BigInt(fraction.padEnd(9, '0').slice(0, 9));

    return negative ? -nanos : nanos;
}

export function formatUsd(decimal: string, maxDecimals = 9): string {
    const nanos = toNanos(decimal);
    const negative = nanos < 0n;
    const unit = 10n ** BigInt(9 - maxDecimals);
    const rounded = ((negative ? -nanos : nanos) + unit / 2n) / unit;
    const factor = 10n ** BigInt(maxDecimals);

    const whole = (rounded / factor).toLocaleString('en-US');
    const fraction = (rounded % factor)
        .toString()
        .padStart(maxDecimals, '0')
        .replace(/0+$/, '')
        .padEnd(2, '0');

    return `${negative ? '-' : ''}$${whole}.${fraction}`;
}
