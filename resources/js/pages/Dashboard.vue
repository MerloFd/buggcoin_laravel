<script setup lang="ts">
import { Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    ChevronLeft,
    ChevronRight,
    Clock,
    Flame,
    PieChart,
    TrendingDown,
    TrendingUp,
    CreditCard,
} from '@lucide/vue';
import { computed, onUnmounted, ref, watchEffect } from 'vue';
import CategoryIcon from '@/components/CategoryIcon.vue';
import MonthPaceChart from '@/components/home/MonthPaceChart.vue';
import LimitCard from '@/components/home/LimitCard.vue';
import PaceBar from '@/components/home/PaceBar.vue';
import Money from '@/components/Money.vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useCountUp } from '@/composables/useCountUp';
import { usePrivacy } from '@/composables/usePrivacy';
import type { Direction } from '@/lib/money';
import { categoryStyle } from '@/lib/categories';
import { formatMoney } from '@/lib/money';
import { dashboard } from '@/routes';
import { index as banks } from '@/routes/banks';
import { index as transactions } from '@/routes/transactions';

type Summary = {
    isCurrent: boolean;
    hasData: boolean;
    daysInMonth: number;
    elapsedDays: number;
    incomeCents: number;
    previousTotalCents: number;
    expenseCents: number;
    balanceCents: number;
    dailyAverageCents: number;
    pending: { count: number; cents: number };
    comparison: {
        day: number;
        currentCents: number;
        previousCents: number;
        percent: number | null;
    };
    biggestExpense: { description: string; cents: number; date: string } | null;
    categories: { name: string; cents: number; share: number }[];
    places: { name: string; cents: number; count: number }[];
    daily: {
        day: number;
        outCents: number;
        inCents: number;
        cumulativeCents: number;
        previousCumulativeCents: number | null;
    }[];
};

type Props = {
    month: string;
    monthLabel: string;
    previousMonth: string;
    nextMonth: string | null;
    hasConnections: boolean;
    summary: Summary;
    free: {
        isCurrent: boolean;
        freeCents: number;
        remainingDays: number;
        perDayCents: number;
        toPayCents: number;
        toPay: {
            description: string;
            date: string;
            cents: number;
            kind: string;
        }[];
        limitCents: number | null;
        limitLeftCents: number | null;
    };
    upcoming: {
        kind: 'bill' | 'scheduled' | 'probable' | 'installment';
        installment?: string;
        description: string;
        date: string | null;
        cents: number;
        direction: Direction;
        category: string | null;
    }[];
    recent: {
        id: number;
        description: string;
        category: string | null;
        date: string;
        direction: Direction;
        amountCents: number;
        status: 'posted' | 'pending';
    }[];
};

const props = defineProps<Props>();

const { hidden } = usePrivacy();
// The hero: free to spend in the current month; income − spending in a closed one.
const heroCents = computed(() =>
    props.free.isCurrent ? props.free.freeCents : props.summary.balanceCents,
);
const balance = useCountUp(() => heroCents.value);
const monthName = computed(() => props.monthLabel.split(' ')[0].toLowerCase());

// The bar takes the same token color as the category icon.
const categoryColor = (name: string): string => categoryStyle(name).color;

type Insight = { icon: LucideIcon; tone: string; text: string };

const insights = computed<Insight[]>(() => {
    const s = props.summary;
    const list: Insight[] = [];
    const money = (cents: number): string =>
        hidden.value ? 'R$ ••••' : formatMoney(cents);

    if (s.comparison.percent !== null) {
        const up = s.comparison.percent > 0;
        const pct = Math.abs(s.comparison.percent);
        const when = s.isCurrent
            ? `até o dia ${s.comparison.day}`
            : 'no mês todo';
        list.push({
            icon: up ? TrendingUp : TrendingDown,
            tone: up ? 'text-expense' : 'text-income',
            text:
                pct === 0
                    ? `Você gastou o mesmo que no mês anterior ${when}.`
                    : `Você gastou ${pct}% ${up ? 'a mais' : 'a menos'} que no mês anterior ${when}.`,
        });
    }

    const top = s.categories[0];

    if (top && top.name !== 'Outras') {
        list.push({
            icon: PieChart,
            tone: 'text-primary',
            text: `${top.name} é onde mais vai o seu dinheiro: ${top.share}% dos gastos (${money(top.cents)}).`,
        });
    }

    if (s.biggestExpense) {
        const [, m, d] = s.biggestExpense.date.split('-');
        list.push({
            icon: Flame,
            tone: 'text-amber',
            text: `Maior gasto: ${s.biggestExpense.description}, ${money(s.biggestExpense.cents)} em ${d}/${m}.`,
        });
    }

    if (s.pending.count > 0) {
        list.push({
            icon: Clock,
            tone: 'text-muted-foreground',
            text: `${s.pending.count} ${s.pending.count === 1 ? 'compra ainda pendente' : 'compras ainda pendentes'} (${money(s.pending.cents)}), que podem mudar até a fatura fechar.`,
        });
    }

    return list;
});

const MONTHS = [
    'janeiro',
    'fevereiro',
    'março',
    'abril',
    'maio',
    'junho',
    'julho',
    'agosto',
    'setembro',
    'outubro',
    'novembro',
    'dezembro',
];
const previousMonthName = computed(
    () => MONTHS[Number(props.previousMonth.split('-')[1]) - 1],
);

const loading = ref(false);

function upcomingLabel(item: Props['upcoming'][number]): string {
    if (item.kind === 'bill') {
        return 'Fatura em aberto';
    }

    const [, m, d] = (item.date ?? '').split('-');
    const when = `${d}/${m}`;

    if (item.kind === 'installment') {
        return `Parcela ${item.installment ?? ''} em ${when}`;
    }

    return item.kind === 'probable'
        ? `Provável em ${when}`
        : `Agendado para ${when}`;
}

// The header shows the title and the month switch.
watchEffect(() =>
    setLayoutProps({
        title: 'Início',
        month: {
            label: props.monthLabel,
            previousHref: dashboard({ query: { month: props.previousMonth } })
                .url,
            nextHref: props.nextMonth
                ? dashboard({ query: { month: props.nextMonth } }).url
                : null,
        },
    }),
);

// Skeleton while another month of Início loads.
const stopStart = router.on('start', (event) => {
    if (event.detail.visit.url.pathname === dashboard().url) {
        loading.value = true;
    }
});
const stopFinish = router.on('finish', () => (loading.value = false));
onUnmounted(() => {
    stopStart();
    stopFinish();
});

const filtered = (query: Record<string, string>) =>
    transactions({ query: { month: props.month, ...query } });
</script>

<template>
    <Head title="Início" />

    <div class="flex flex-col gap-6">
        <div
            v-if="loading"
            class="flex flex-col gap-4"
            aria-busy="true"
            aria-label="Carregando o resumo do mês"
        >
            <Skeleton class="h-40 w-full" />
            <Skeleton class="h-24 w-full" />
            <Skeleton class="h-52 w-full" />
        </div>

        <div
            v-else-if="!summary.hasData"
            class="flex flex-col items-center gap-3 rounded-md border border-border bg-card px-6 py-10 text-center"
        >
            <p class="font-medium">Nada registrado em {{ monthName }}</p>
            <p class="text-sm text-muted-foreground">
                {{
                    hasConnections
                        ? 'Quando as transações chegarem, o resumo do mês aparece aqui.'
                        : 'Conecte um banco para o resumo do mês aparecer aqui.'
                }}
            </p>
            <Button as-child class="h-11">
                <Link :href="banks()">{{
                    hasConnections ? 'Ir para Bancos' : 'Conectar banco'
                }}</Link>
            </Button>
        </div>

        <!-- Desktop: summary on the left, chart and lists on the right. -->
        <div
            v-else
            class="grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-start"
        >
            <div class="flex flex-col gap-6 lg:col-span-5">
                <section
                    class="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
                    aria-label="Entradas menos saídas do mês"
                >
                    <p
                        class="text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                    >
                        {{
                            free.isCurrent
                                ? 'LIVRE PARA GASTAR ATÉ O FIM DO MÊS'
                                : `ENTRADAS − SAÍDAS DE ${monthName.toUpperCase()}`
                        }}
                    </p>
                    <p
                        class="font-display text-[40px] leading-[44px] font-bold tabular-nums"
                        :class="{
                            'text-expense': heroCents < 0 && !hidden,
                        }"
                    >
                        <span v-if="hidden">R$ ••••</span>
                        <span v-else>{{ formatMoney(balance) }}</span>
                    </p>
                    <p
                        v-if="free.isCurrent"
                        class="text-sm text-muted-foreground"
                    >
                        <template v-if="free.freeCents > 0">
                            <Money
                                :cents="free.perDayCents"
                                class="font-medium text-foreground"
                            />
                            por dia ·
                            {{ free.remainingDays }}
                            {{ free.remainingDays === 1 ? 'dia' : 'dias' }},
                            contando hoje
                        </template>
                        <template v-else>
                            Os gastos e o que falta pagar já passaram do que
                            entrou no mês.
                        </template>
                    </p>
                    <div
                        class="grid gap-3 border-t border-border pt-3"
                        :class="free.isCurrent ? 'grid-cols-3' : 'grid-cols-2'"
                    >
                        <div class="flex flex-col gap-0.5">
                            <span class="text-xs text-muted-foreground"
                                >Entradas</span
                            >
                            <Money
                                :cents="summary.incomeCents"
                                direction="in"
                                class="text-sm font-medium"
                            />
                        </div>
                        <div class="flex flex-col gap-0.5">
                            <span class="text-xs text-muted-foreground"
                                >Saídas</span
                            >
                            <Money
                                :cents="summary.expenseCents"
                                direction="out"
                                class="text-sm font-medium"
                            />
                            <span
                                v-if="summary.pending.cents > 0"
                                class="text-[11px] text-muted-foreground"
                                >inclui
                                <Money :cents="summary.pending.cents" />
                                pendentes</span
                            >
                        </div>
                        <div
                            v-if="free.isCurrent"
                            class="flex flex-col gap-0.5"
                        >
                            <span class="text-xs text-muted-foreground"
                                >A pagar no mês</span
                            >
                            <Money
                                :cents="free.toPayCents"
                                direction="out"
                                class="text-sm font-medium"
                            />
                            <span
                                v-if="free.toPay.length"
                                class="text-[11px] text-muted-foreground"
                                >{{ free.toPay.length }}
                                {{ free.toPay.length === 1 ? 'item' : 'itens' }}
                                previstos</span
                            >
                        </div>
                    </div>
                </section>

                <LimitCard
                    v-if="summary.isCurrent"
                    :month="month"
                    :month-name="monthName"
                    :limit-cents="free.limitCents"
                    :spent-cents="summary.expenseCents"
                    :to-pay-cents="free.toPayCents"
                    :elapsed-days="summary.elapsedDays"
                    :days-in-month="summary.daysInMonth"
                />

                <PaceBar
                    v-if="
                        summary.isCurrent &&
                        free.limitCents === null &&
                        summary.previousTotalCents > 0
                    "
                    :spent-cents="summary.comparison.currentCents"
                    :reference-cents="summary.previousTotalCents"
                    :elapsed-days="summary.elapsedDays"
                    :days-in-month="summary.daysInMonth"
                    :previous-month-name="previousMonthName"
                />

                <section v-if="upcoming.length" aria-label="O que vem aí">
                    <h2
                        class="pb-2 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                    >
                        O QUE VEM AÍ · PRÓXIMOS 30 DIAS
                    </h2>
                    <ul class="rounded-md border border-border bg-card px-4">
                        <li
                            v-for="(item, index) in upcoming.slice(0, 6)"
                            :key="index"
                            class="flex min-h-14 items-center gap-3 border-b border-border py-2 last:border-b-0"
                        >
                            <span
                                v-if="item.kind === 'bill'"
                                class="flex size-9 shrink-0 items-center justify-center rounded-md bg-secondary"
                                aria-hidden="true"
                            >
                                <CreditCard class="size-4 text-amber" />
                            </span>
                            <CategoryIcon v-else :category="item.category" />
                            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="truncate text-sm font-medium">{{
                                    item.description
                                }}</span>
                                <span class="text-xs text-muted-foreground">{{
                                    upcomingLabel(item)
                                }}</span>
                            </div>
                            <Money
                                :cents="item.cents"
                                :direction="item.direction"
                                class="text-sm font-medium"
                                :class="{
                                    'opacity-70': item.kind === 'probable',
                                }"
                            />
                        </li>
                    </ul>
                    <p class="pt-1.5 text-[11px] text-muted-foreground">
                        "Provável" vem do seu histórico: algo que se repetiu nos
                        últimos meses no mesmo dia. Não entra em nenhum total.
                    </p>
                </section>

                <section v-if="insights.length" aria-label="Destaques do mês">
                    <h2
                        class="pb-2 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                    >
                        DESTAQUES
                    </h2>
                    <ul class="flex flex-col gap-2">
                        <li
                            v-for="(insight, index) in insights"
                            :key="index"
                            class="flex gap-3 rounded-md border border-border bg-card p-3"
                        >
                            <component
                                :is="insight.icon"
                                class="mt-0.5 size-4 shrink-0"
                                :class="insight.tone"
                                aria-hidden="true"
                            />
                            <p class="text-sm leading-5">{{ insight.text }}</p>
                        </li>
                    </ul>
                </section>
            </div>

            <div class="flex flex-col gap-6 lg:col-span-7">
                <section
                    class="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
                    aria-label="Ritmo do mês"
                >
                    <div class="flex items-baseline justify-between gap-2">
                        <h2
                            class="text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                        >
                            RITMO DO MÊS
                        </h2>
                        <span class="text-xs text-muted-foreground"
                            >média de
                            <Money
                                :cents="summary.dailyAverageCents"
                            />/dia</span
                        >
                    </div>
                    <MonthPaceChart
                        :days="summary.daily"
                        :elapsed-days="summary.elapsedDays"
                        :is-current="summary.isCurrent"
                        :daily-average-cents="summary.dailyAverageCents"
                        :to-pay="free.toPay"
                        :limit-cents="free.limitCents"
                    />
                </section>

                <section
                    v-if="summary.categories.length"
                    aria-label="Gastos por categoria"
                >
                    <h2
                        class="pb-2 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                    >
                        ONDE FOI O DINHEIRO
                    </h2>
                    <ul
                        class="flex flex-col gap-1 rounded-md border border-border bg-card p-2"
                    >
                        <li
                            v-for="category in summary.categories"
                            :key="category.name"
                        >
                            <component
                                :is="category.name === 'Outras' ? 'div' : Link"
                                v-bind="
                                    category.name === 'Outras'
                                        ? {}
                                        : {
                                              href: filtered({
                                                  category: category.name,
                                              }),
                                          }
                                "
                                class="flex gap-3 rounded-md p-2 transition-colors"
                                :class="{
                                    'hover:bg-accent':
                                        category.name !== 'Outras',
                                }"
                            >
                                <CategoryIcon
                                    :category="category.name"
                                    size="sm"
                                />
                                <div
                                    class="flex min-w-0 flex-1 flex-col gap-1.5"
                                >
                                    <div
                                        class="flex items-baseline justify-between gap-2 text-sm"
                                    >
                                        <span class="truncate">{{
                                            category.name
                                        }}</span>
                                        <span
                                            class="flex shrink-0 items-baseline gap-2"
                                        >
                                            <span
                                                class="text-xs text-muted-foreground tabular-nums"
                                                >{{ category.share }}%</span
                                            >
                                            <Money
                                                :cents="category.cents"
                                                class="font-medium"
                                            />
                                        </span>
                                    </div>
                                    <div
                                        class="h-1.5 overflow-hidden rounded-xs bg-muted"
                                        role="progressbar"
                                        :aria-valuenow="category.share"
                                        aria-valuemin="0"
                                        aria-valuemax="100"
                                        :aria-label="`${category.name}: ${category.share}% dos gastos`"
                                    >
                                        <div
                                            class="h-full rounded-xs"
                                            :style="{
                                                width: `${Math.max(category.share, 2)}%`,
                                                background: categoryColor(
                                                    category.name,
                                                ),
                                            }"
                                        />
                                    </div>
                                </div>
                            </component>
                        </li>
                    </ul>
                </section>

                <section
                    v-if="summary.places.length"
                    aria-label="Onde mais gastou"
                >
                    <h2
                        class="pb-2 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                    >
                        ONDE MAIS GASTOU
                    </h2>
                    <ol class="rounded-md border border-border bg-card px-2">
                        <li
                            v-for="(place, index) in summary.places"
                            :key="place.name"
                            class="border-b border-border last:border-b-0"
                        >
                            <Link
                                :href="filtered({ q: place.name })"
                                class="flex min-h-12 items-center gap-3 rounded-md px-2 py-2 transition-colors hover:bg-accent"
                            >
                                <span
                                    class="w-4 font-mono text-xs text-muted-foreground tabular-nums"
                                    >{{ index + 1 }}</span
                                >
                                <div class="flex min-w-0 flex-1 flex-col">
                                    <span
                                        class="truncate text-sm font-medium"
                                        >{{ place.name }}</span
                                    >
                                    <span class="text-xs text-muted-foreground"
                                        >{{ place.count }}
                                        {{
                                            place.count === 1
                                                ? 'compra'
                                                : 'compras'
                                        }}</span
                                    >
                                </div>
                                <Money
                                    :cents="place.cents"
                                    class="text-sm font-medium"
                                />
                            </Link>
                        </li>
                    </ol>
                </section>

                <section aria-label="Transações recentes">
                    <div class="flex items-center justify-between pb-1">
                        <h2
                            class="text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                        >
                            RECENTES
                        </h2>
                        <Link
                            :href="transactions({ query: { month } })"
                            class="flex min-h-11 items-center text-sm font-medium text-primary"
                            >Ver todas</Link
                        >
                    </div>
                    <ul class="rounded-md border border-border bg-card px-4">
                        <li
                            v-for="item in recent"
                            :key="item.id"
                            class="flex min-h-14 items-center gap-3 border-b border-border py-2 last:border-b-0"
                        >
                            <CategoryIcon :category="item.category" />
                            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="truncate text-sm font-medium">{{
                                    item.description
                                }}</span>
                                <span class="text-xs text-muted-foreground"
                                    >{{ item.date
                                    }}{{
                                        item.category
                                            ? ` · ${item.category}`
                                            : ''
                                    }}{{
                                        item.status === 'pending'
                                            ? ' · pendente'
                                            : ''
                                    }}</span
                                >
                            </div>
                            <Money
                                :cents="item.amountCents"
                                :direction="item.direction"
                                class="text-sm font-medium"
                            />
                        </li>
                    </ul>
                </section>

                <p class="text-xs leading-5 text-muted-foreground">
                    Transferências entre suas contas e pagamento de fatura ficam
                    fora dos totais, para nenhum gasto contar duas vezes.
                </p>
            </div>
        </div>
    </div>
</template>
