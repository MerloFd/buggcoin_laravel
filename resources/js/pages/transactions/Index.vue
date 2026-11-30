<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    Clock,
    PencilLine,
    RefreshCw,
    WifiOff,
} from '@lucide/vue';
import { onUnmounted, ref } from 'vue';
import Money from '@/components/Money.vue';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { usePrivacy } from '@/composables/usePrivacy';
import type { Direction } from '@/lib/money';
import { formatForeign } from '@/lib/money';
import { index as banks, syncAll } from '@/routes/banks';
import { index } from '@/routes/transactions';

type Source = 'all' | 'pluggy' | 'manual';

type Item = {
    id: number;
    description: string;
    category: string | null;
    origin: string;
    accountType: string | null;
    initials: string | null;
    source: 'pluggy' | 'manual';
    direction: Direction;
    status: 'posted' | 'pending';
    amountCents: number;
    original: { cents: number; currency: string } | null;
};

const props = defineProps<{
    month: string;
    monthLabel: string;
    previousMonth: string;
    nextMonth: string | null;
    source: Source;
    hasConnections: boolean;
    days: { date: string; label: string; items: Item[] }[];
}>();

const filters: { value: Source; label: string }[] = [
    { value: 'all', label: 'Todas' },
    { value: 'pluggy', label: 'Do banco' },
    { value: 'manual', label: 'Manuais' },
];

const { hidden } = usePrivacy();
const loading = ref(false);
const failed = ref(false);

function visit(month: string, source: Source): void {
    router.get(
        index({
            query: { month, source: source === 'all' ? undefined : source },
        }).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
            onStart: () => {
                loading.value = true;
                failed.value = false;
            },
            onFinish: () => (loading.value = false),
            onNetworkError: () => {
                failed.value = true;

                return false;
            },
        },
    );
}

function subtitle(item: Item): string {
    return [item.category, item.origin, item.accountType]
        .filter(Boolean)
        .join(' · ');
}

const stopRetry = router.on('navigate', () => (failed.value = false));
onUnmounted(stopRetry);
</script>

<template>
    <Head title="Transações" />

    <div class="flex flex-col gap-4">
        <div class="flex h-11 items-center justify-between">
            <h1 class="font-display text-[22px] leading-7 font-semibold">
                Transações
            </h1>
            <div class="flex items-center">
                <button
                    type="button"
                    class="flex size-11 items-center justify-center rounded-md text-muted-foreground hover:text-foreground"
                    aria-label="Mês anterior"
                    @click="visit(previousMonth, source)"
                >
                    <ChevronLeft class="size-5" />
                </button>
                <span
                    class="min-w-[9.5rem] text-center text-sm font-medium tabular-nums"
                    aria-live="polite"
                    >{{ monthLabel }}</span
                >
                <button
                    type="button"
                    class="flex size-11 items-center justify-center rounded-md text-muted-foreground hover:text-foreground disabled:opacity-30"
                    aria-label="Próximo mês"
                    :disabled="nextMonth === null"
                    @click="nextMonth && visit(nextMonth, source)"
                >
                    <ChevronRight class="size-5" />
                </button>
            </div>
        </div>

        <div class="flex gap-2" role="group" aria-label="Filtrar por origem">
            <button
                v-for="filter in filters"
                :key="filter.value"
                type="button"
                class="h-11 rounded-sm border px-3 text-[13px] font-medium transition-colors"
                :class="
                    source === filter.value
                        ? 'border-primary bg-secondary text-foreground'
                        : 'border-border text-muted-foreground hover:text-foreground'
                "
                :aria-pressed="source === filter.value"
                @click="visit(month, filter.value)"
            >
                {{ filter.label }}
            </button>
        </div>

        <div
            v-if="failed"
            class="flex flex-col items-center gap-3 rounded-md border border-border bg-card p-6 text-center"
            role="alert"
        >
            <WifiOff class="size-6 text-muted-foreground" />
            <p class="text-sm text-muted-foreground">
                Não foi possível carregar as transações.
            </p>
            <Button variant="outline" @click="visit(month, source)"
                >Tentar de novo</Button
            >
        </div>

        <div
            v-else-if="loading"
            class="flex flex-col gap-3"
            aria-busy="true"
            aria-label="Carregando transações"
        >
            <Skeleton class="h-4 w-28" />
            <div v-for="n in 6" :key="n" class="flex items-center gap-3">
                <Skeleton class="size-9" />
                <div class="flex flex-1 flex-col gap-1.5">
                    <Skeleton class="h-4 w-2/3" />
                    <Skeleton class="h-3 w-1/2" />
                </div>
                <Skeleton class="h-4 w-20" />
            </div>
        </div>

        <div
            v-else-if="days.length === 0"
            class="flex flex-col items-center gap-3 rounded-md border border-border bg-card px-6 py-10 text-center"
        >
            <p class="font-medium">
                Nenhuma transação em
                {{ monthLabel.split(' ')[0].toLowerCase() }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{
                    hasConnections
                        ? 'Sincronize para buscar as novidades dos seus bancos.'
                        : 'Conecte um banco para as transações entrarem sozinhas.'
                }}
            </p>
            <Form
                v-if="hasConnections"
                v-bind="syncAll.form()"
                v-slot="{ processing }"
            >
                <Button type="submit" class="h-11" :disabled="processing">
                    <RefreshCw /> Sincronizar agora
                </Button>
            </Form>
            <Button v-else as-child class="h-11">
                <Link :href="banks()">Conectar banco</Link>
            </Button>
        </div>

        <section
            v-for="day in days"
            v-else
            :key="day.date"
            :aria-label="day.label"
        >
            <h2
                class="pt-1 pb-1.5 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
            >
                {{ day.label }}
            </h2>
            <ul>
                <li
                    v-for="item in day.items"
                    :key="item.id"
                    class="flex min-h-14 items-center gap-3 border-b border-border py-2"
                >
                    <div
                        v-if="item.source === 'pluggy'"
                        class="flex size-9 shrink-0 items-center justify-center rounded-md bg-secondary font-display text-[13px] font-semibold text-primary"
                        aria-hidden="true"
                    >
                        {{ item.initials }}
                    </div>
                    <div
                        v-else
                        class="flex size-9 shrink-0 items-center justify-center rounded-md border border-dashed border-muted-foreground"
                        aria-hidden="true"
                    >
                        <PencilLine class="size-4 text-muted-foreground" />
                    </div>

                    <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <span class="truncate text-sm font-medium">{{
                            item.description
                        }}</span>
                        <span class="truncate text-xs text-muted-foreground">
                            {{ subtitle(item) }}
                        </span>
                        <span
                            v-if="item.status === 'pending'"
                            class="flex w-fit items-center gap-1 rounded-xs bg-muted px-1.5 py-0.5 text-[11px] text-muted-foreground"
                        >
                            <Clock class="size-3" aria-hidden="true" />
                            Pendente
                        </span>
                    </div>

                    <div class="flex shrink-0 flex-col items-end gap-0.5">
                        <Money
                            :cents="item.amountCents"
                            :direction="item.direction"
                            class="text-sm font-medium"
                        />
                        <span
                            v-if="item.original && !hidden"
                            class="font-mono text-[11px] text-muted-foreground tabular-nums"
                        >
                            {{
                                formatForeign(
                                    item.original.cents,
                                    item.original.currency,
                                )
                            }}
                        </span>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
