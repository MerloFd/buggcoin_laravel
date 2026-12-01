<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { CalendarClock, CreditCard } from '@lucide/vue';
import { computed } from 'vue';
import CategoryIcon from '@/components/CategoryIcon.vue';
import Money from '@/components/Money.vue';
import { usePrivacy } from '@/composables/usePrivacy';
import { formatMoney } from '@/lib/money';

type Plan = {
    description: string;
    category: string | null;
    installmentCents: number;
    paid: number;
    total: number;
    remaining: number;
    remainingCents: number;
    nextOn: string | null;
    endsOn: string;
};

const props = defineProps<{
    totalOwedCents: number;
    bills: {
        account: string;
        bank: string;
        cents: number;
        dueOn: string | null;
        limitCents: number | null;
    }[];
    plans: Plan[];
    months: {
        month: string;
        installmentsCents: number;
        billsCents: number;
        totalCents: number;
    }[];
}>();

setLayoutProps({ title: 'Compromissos', month: null });

const { hidden } = usePrivacy();

const MONTHS = [
    'jan',
    'fev',
    'mar',
    'abr',
    'mai',
    'jun',
    'jul',
    'ago',
    'set',
    'out',
    'nov',
    'dez',
];

const monthShort = (ym: string): string => {
    const [y, m] = ym.split('-');

    return `${MONTHS[Number(m) - 1]}/${y.slice(2)}`;
};
const date = (iso: string): string => {
    const [, m, d] = iso.split('-');

    return `${d}/${m}`;
};
const usage = (cents: number, limit: number): number =>
    Math.round((cents * 100) / limit);

const maxMonth = computed(() =>
    Math.max(1, ...props.months.map((month) => month.totalCents)),
);
const activePlans = computed(() =>
    props.plans.filter((plan) => plan.remaining > 0),
);
</script>

<template>
    <Head title="Compromissos" />

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start">
        <div class="flex flex-col gap-6 lg:col-span-5">
            <section
                class="flex flex-col gap-2 rounded-md border border-border bg-card p-4"
                aria-label="Total comprometido"
            >
                <p
                    class="text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                >
                    VOCÊ DEVE NOS PRÓXIMOS MESES
                </p>
                <p
                    class="font-display text-[40px] leading-[44px] font-bold tabular-nums"
                >
                    {{ hidden ? 'R$ ••••' : formatMoney(totalOwedCents) }}
                </p>
                <p class="text-sm text-muted-foreground">
                    Fatura aberta mais as parcelas que ainda faltam.
                </p>
            </section>

            <section aria-label="Faturas abertas">
                <h2
                    class="pb-2 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                >
                    FATURA ABERTA
                </h2>
                <div
                    v-if="bills.length === 0"
                    class="rounded-md border border-border bg-card p-4 text-sm text-muted-foreground"
                >
                    Nenhuma fatura em aberto.
                </div>
                <article
                    v-for="bill in bills"
                    :key="bill.account"
                    class="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-md bg-secondary"
                            aria-hidden="true"
                        >
                            <CreditCard class="size-4 text-amber" />
                        </span>
                        <div class="flex min-w-0 flex-1 flex-col">
                            <span class="truncate text-sm font-medium">{{
                                bill.account
                            }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                bill.dueOn
                                    ? `${bill.bank} · vence em ${date(bill.dueOn)}`
                                    : bill.bank
                            }}</span>
                        </div>
                        <Money
                            :cents="bill.cents"
                            direction="out"
                            class="text-base font-medium"
                        />
                    </div>
                    <div v-if="bill.limitCents" class="flex flex-col gap-1.5">
                        <div
                            class="h-2 overflow-hidden rounded-xs bg-muted"
                            role="progressbar"
                            :aria-valuenow="usage(bill.cents, bill.limitCents)"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-label="Uso do limite"
                        >
                            <div
                                class="h-full rounded-xs bg-amber"
                                :style="{
                                    width: `${Math.min(100, usage(bill.cents, bill.limitCents))}%`,
                                }"
                            />
                        </div>
                        <span class="text-xs text-muted-foreground"
                            >{{ usage(bill.cents, bill.limitCents) }}% do limite
                            de <Money :cents="bill.limitCents"
                        /></span>
                    </div>
                </article>
            </section>
        </div>

        <div class="flex flex-col gap-6 lg:col-span-7">
            <section
                class="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
                aria-label="Próximos meses"
            >
                <h2
                    class="text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                >
                    PRÓXIMOS MESES
                </h2>
                <ul class="flex flex-col gap-3">
                    <li
                        v-for="month in months"
                        :key="month.month"
                        class="grid grid-cols-[3.5rem_1fr_auto] items-center gap-3"
                    >
                        <span class="text-sm text-muted-foreground">{{
                            monthShort(month.month)
                        }}</span>
                        <div
                            class="flex h-3 overflow-hidden rounded-xs bg-muted"
                            aria-hidden="true"
                        >
                            <div
                                class="h-full bg-amber"
                                :style="{
                                    width: `${(month.billsCents * 100) / maxMonth}%`,
                                }"
                            />
                            <div
                                class="h-full bg-primary"
                                :style="{
                                    width: `${(month.installmentsCents * 100) / maxMonth}%`,
                                }"
                            />
                        </div>
                        <Money
                            :cents="month.totalCents"
                            class="text-sm font-medium"
                        />
                    </li>
                </ul>
                <p
                    class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground"
                >
                    <span class="flex items-center gap-1.5"
                        ><span class="size-2.5 rounded-xs bg-amber" />Fatura
                        aberta</span
                    >
                    <span class="flex items-center gap-1.5"
                        ><span
                            class="size-2.5 rounded-xs bg-primary"
                        />Parcelas</span
                    >
                </p>
            </section>

            <section aria-label="Parcelamentos">
                <h2
                    class="pb-2 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                >
                    PARCELAMENTOS
                </h2>
                <div
                    v-if="activePlans.length === 0"
                    class="flex flex-col items-center gap-2 rounded-md border border-border bg-card px-6 py-10 text-center"
                >
                    <CalendarClock
                        class="size-6 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <p class="font-medium">Nenhuma compra parcelada</p>
                    <p class="text-sm text-muted-foreground">
                        Quando o banco trouxer uma compra em parcelas, ela
                        aparece aqui com o que falta pagar.
                    </p>
                </div>
                <ul v-else class="flex flex-col gap-2">
                    <li
                        v-for="plan in activePlans"
                        :key="plan.description"
                        class="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
                    >
                        <div class="flex items-center gap-3">
                            <CategoryIcon :category="plan.category" />
                            <div class="flex min-w-0 flex-1 flex-col">
                                <span class="truncate text-sm font-medium">{{
                                    plan.description
                                }}</span>
                                <span class="text-xs text-muted-foreground"
                                    >{{ plan.total }}× de
                                    <Money :cents="plan.installmentCents" /> ·
                                    termina em
                                    {{
                                        monthShort(plan.endsOn.slice(0, 7))
                                    }}</span
                                >
                            </div>
                            <div class="flex flex-col items-end">
                                <Money
                                    :cents="plan.remainingCents"
                                    class="text-sm font-medium"
                                />
                                <span class="text-[11px] text-muted-foreground"
                                    >faltam {{ plan.remaining }}</span
                                >
                            </div>
                        </div>
                        <div class="flex items-center gap-3">
                            <div
                                class="flex h-2 flex-1 gap-0.5"
                                role="progressbar"
                                :aria-valuenow="plan.paid"
                                aria-valuemin="0"
                                :aria-valuemax="plan.total"
                                :aria-label="`${plan.paid} de ${plan.total} parcelas pagas`"
                            >
                                <span
                                    v-for="n in plan.total"
                                    :key="n"
                                    class="h-full flex-1 rounded-xs"
                                    :class="
                                        n <= plan.paid
                                            ? 'bg-primary'
                                            : 'bg-muted'
                                    "
                                />
                            </div>
                            <span
                                class="shrink-0 font-mono text-xs text-muted-foreground tabular-nums"
                                >{{ plan.paid }} de {{ plan.total }}</span
                            >
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
