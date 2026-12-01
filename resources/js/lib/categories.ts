import type { LucideIcon } from '@lucide/vue';
import {
    ArrowLeftRight,
    Car,
    Dumbbell,
    HeartPulse,
    House,
    Laptop,
    Repeat,
    ShoppingBag,
    ShoppingCart,
    Sparkles,
    Tag,
    Utensils,
    Wallet,
    Wifi,
} from '@lucide/vue';

export type CategoryStyle = { icon: LucideIcon; color: string };

// Colors are design tokens only; the icon carries the meaning, color only helps.
const KNOWN: Record<string, CategoryStyle> = {
    alimentação: { icon: Utensils, color: 'var(--amber)' },
    mercado: { icon: ShoppingCart, color: 'var(--income)' },
    moradia: { icon: House, color: 'var(--primary)' },
    transporte: { icon: Car, color: 'var(--chart-5)' },
    saúde: { icon: HeartPulse, color: 'var(--expense)' },
    compras: { icon: ShoppingBag, color: 'var(--amber)' },
    assinaturas: { icon: Repeat, color: 'var(--primary)' },
    serviços: { icon: Wifi, color: 'var(--chart-5)' },
    salário: { icon: Wallet, color: 'var(--income)' },
    'renda extra': { icon: Laptop, color: 'var(--income)' },
    transferências: { icon: ArrowLeftRight, color: 'var(--muted-foreground)' },
    pix: { icon: ArrowLeftRight, color: 'var(--primary)' },
    lazer: { icon: Sparkles, color: 'var(--amber)' },
    academia: { icon: Dumbbell, color: 'var(--expense)' },
};

// Suggested when typing a manual entry.
export const KNOWN_CATEGORIES = [
    'Alimentação',
    'Mercado',
    'Moradia',
    'Transporte',
    'Saúde',
    'Compras',
    'Assinaturas',
    'Serviços',
    'Lazer',
    'Salário',
    'Renda extra',
];

export function categoryStyle(name: string | null): CategoryStyle {
    return (
        KNOWN[(name ?? '').toLowerCase()] ?? {
            icon: Tag,
            color: 'var(--muted-foreground)',
        }
    );
}
