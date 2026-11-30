export type Direction = 'in' | 'out';

const brl = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});

/**
 * Integer cents to "R$ 52,90", with a real minus sign (−) for money going out and
 * a plus sign for money coming in, so direction never depends on color alone.
 */
export function formatMoney(cents: number, direction?: Direction): string {
    const value = brl.format(Math.abs(cents) / 100);

    if (direction === 'out') {
        return `−${value}`;
    }

    if (direction === 'in') {
        return `+${value}`;
    }

    return cents < 0 ? `−${value}` : value;
}

export function formatForeign(cents: number, currency: string): string {
    return new Intl.NumberFormat('pt-BR', {
        style: 'currency',
        currency,
    }).format(cents / 100);
}
