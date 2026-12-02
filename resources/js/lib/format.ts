export function formatMoney(minor: number, currency = 'INR'): string {
    const value = minor / 100;

    try {
        return new Intl.NumberFormat('en-IN', {
            style: 'currency',
            currency,
            maximumFractionDigits: 2,
        }).format(value);
    } catch {
        return `${currency} ${value.toFixed(2)}`;
    }
}

export function formatNumber(value: number): string {
    return new Intl.NumberFormat('en-IN', {
        maximumFractionDigits: 2,
    }).format(value);
}

export function formatCompactMoney(minor: number, currency = 'INR'): string {
    const value = Math.abs(minor) / 100;

    if (value >= 10000000) {
        return `${minor < 0 ? '-' : ''}${(value / 10000000).toFixed(2)} Cr`;
    }

    if (value >= 100000) {
        return `${minor < 0 ? '-' : ''}${(value / 100000).toFixed(2)} L`;
    }

    if (value >= 1000) {
        return `${minor < 0 ? '-' : ''}${(value / 1000).toFixed(1)}k`;
    }

    return formatMoney(minor, currency);
}

export function percentChange(
    current: number,
    previous: number,
): number | null {
    if (previous === 0) {
        return current === 0 ? 0 : null;
    }

    return Math.round(((current - previous) / Math.abs(previous)) * 100);
}

export function titleCase(value: string): string {
    return value
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (character) => character.toUpperCase());
}

export function today(): string {
    return new Date().toISOString().slice(0, 10);
}

export function monthStart(): string {
    const date = new Date();
    date.setDate(1);

    return date.toISOString().slice(0, 10);
}
