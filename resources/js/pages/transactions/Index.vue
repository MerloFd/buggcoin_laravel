<script setup lang="ts">
import { Form, Head, Link, router, setLayoutProps } from '@inertiajs/vue3';
import {
    ChevronLeft,
    ChevronRight,
    Clock,
    PencilLine,
    RefreshCw,
    Search,
    WifiOff,
    X,
} from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, onUnmounted, ref, watchEffect } from 'vue';
import CategoryIcon from '@/components/CategoryIcon.vue';
import Money from '@/components/Money.vue';
import ReconciliationBanner from '@/components/ReconciliationBanner.vue';
import type { Suggestion } from '@/components/ReconciliationBanner.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { usePrivacy } from '@/composables/usePrivacy';
import { useShell } from '@/composables/useShell';
import type { Direction } from '@/lib/money';
import { formatForeign } from '@/lib/money';
import { index as banks, syncAll } from '@/routes/banks';
import { destroy, index } from '@/routes/transactions';

type Source = 'all' | 'pluggy' | 'manual';

type Item = {
    id: number;
    description: string;
    occurredOn: string;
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
    search: string;
    category: string;
    hasConnections: boolean;
    reconciliations: Suggestion[];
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

type Query = { month: string; source: Source; q: string; category: string };

function visit(
    month: string,
    source: Source,
    changes: Partial<Query> = {},
): void {
    const next: Query = {
        month,
        source,
        q: props.search,
        category: props.category,
        ...changes,
    };

    router.get(
        index({
            query: {
                month: next.month,
                source: next.source === 'all' ? undefined : next.source,
                q: next.q || undefined,
                category: next.category || undefined,
            },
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

const query = ref(props.search);
const searchNow = useDebounceFn(
    () => visit(props.month, props.source, { q: query.value.trim() }),
    300,
);

const { editEntry } = useShell();
const selected = ref<Item | null>(null);
const detailOpen = computed({
    get: () => selected.value !== null,
    set: (open: boolean) => {
        if (!open) {
            selected.value = null;
        }
    },
});

const hrefFor = (month: string): string =>
    index({
        query: {
            month,
            source: props.source === 'all' ? undefined : props.source,
            q: props.search || undefined,
            category: props.category || undefined,
        },
    }).url;

watchEffect(() =>
    setLayoutProps({
        title: 'Transações',
        month: {
            label: props.monthLabel,
            previousHref: hrefFor(props.previousMonth),
            nextHref: props.nextMonth ? hrefFor(props.nextMonth) : null,
        },
    }),
);

// Only manual entries can be changed; bank transactions come from the bank.
function editSelected(item: Item): void {
    selected.value = null;
    editEntry({
        id: item.id,
        direction: item.direction,
        amountCents: item.amountCents,
        description: item.description,
        category: item.category,
        occurredOn: item.occurredOn,
    });
}

function removeManual(id: number): void {
    router.delete(destroy(id).url, {
        preserveScroll: true,
        onSuccess: () => (selected.value = null),
    });
}

const stopRetry = router.on('navigate', () => (failed.value = false));
onUnmounted(stopRetry);
</script>

<template>
    <Head title="Transações" />

    <div class="flex flex-col gap-4 lg:mx-auto lg:max-w-3xl">
        <ReconciliationBanner
            v-for="suggestion in reconciliations"
            :key="suggestion.id"
            :suggestion="suggestion"
        />

        <label class="relative block">
            <span class="sr-only">Buscar transação</span>
            <Search
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <input
                v-model="query"
                type="search"
                placeholder="Buscar: iFood, Uber, mercado…"
                class="h-11 w-full rounded-md border border-border bg-card pr-3 pl-9 text-sm placeholder:text-muted-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                @input="searchNow"
            />
        </label>

        <div v-if="category" class="flex">
            <button
                type="button"
                class="flex h-9 items-center gap-2 rounded-sm border border-primary bg-secondary pr-2 pl-1.5 text-[13px] font-medium"
                :aria-label="`Remover filtro de categoria ${category}`"
                @click="visit(month, source, { category: '' })"
            >
                <CategoryIcon :category="category" size="sm" />
                {{ category }}
                <X class="size-4 text-muted-foreground" />
            </button>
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
                    class="border-b border-border"
                >
                    <button
                        type="button"
                        class="flex min-h-14 w-full items-center gap-3 rounded-md py-2 text-left transition-colors hover:bg-accent/50 focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        :aria-label="`Ver detalhes de ${item.description}`"
                        @click="selected = item"
                    >
                        <CategoryIcon
                            v-if="item.source === 'pluggy'"
                            :category="item.category"
                        />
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
                            <span
                                class="truncate text-xs text-muted-foreground"
                            >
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
                    </button>
                </li>
            </ul>
        </section>

        <Dialog v-model:open="detailOpen">
            <DialogContent v-if="selected">
                <DialogHeader class="items-center text-center">
                    <CategoryIcon :category="selected.category" />
                    <DialogTitle>{{ selected.description }}</DialogTitle>
                    <DialogDescription>
                        {{ selected.category ?? 'Sem categoria' }}
                    </DialogDescription>
                </DialogHeader>
                <p class="text-center font-display text-3xl font-bold">
                    <Money
                        :cents="selected.amountCents"
                        :direction="selected.direction"
                        class="font-display"
                    />
                </p>
                <dl
                    class="divide-y divide-border rounded-md border border-border text-sm"
                >
                    <div class="flex justify-between gap-3 p-3">
                        <dt class="text-muted-foreground">Origem</dt>
                        <dd class="text-right">
                            {{ selected.origin
                            }}{{
                                selected.accountType
                                    ? ` · ${selected.accountType}`
                                    : ''
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 p-3">
                        <dt class="text-muted-foreground">Tipo</dt>
                        <dd>
                            {{
                                selected.direction === 'in'
                                    ? 'Entrada'
                                    : 'Saída'
                            }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 p-3">
                        <dt class="text-muted-foreground">Status</dt>
                        <dd>
                            {{
                                selected.status === 'pending'
                                    ? 'Pendente: pode mudar até a fatura fechar'
                                    : 'Efetivada'
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="selected.original && !hidden"
                        class="flex justify-between gap-3 p-3"
                    >
                        <dt class="text-muted-foreground">Valor original</dt>
                        <dd class="font-mono tabular-nums">
                            {{
                                formatForeign(
                                    selected.original.cents,
                                    selected.original.currency,
                                )
                            }}
                        </dd>
                    </div>
                </dl>
                <Button
                    v-if="selected.category"
                    variant="outline"
                    class="h-11"
                    @click="
                        visit(month, source, {
                            category: selected.category ?? '',
                            q: '',
                        });
                        selected = null;
                    "
                >
                    Ver tudo de {{ selected.category }}
                </Button>
                <Button
                    v-if="selected.source === 'manual'"
                    variant="outline"
                    class="h-11"
                    @click="editSelected(selected)"
                >
                    Editar lançamento
                </Button>
                <Button
                    v-if="selected.source === 'manual'"
                    variant="ghost"
                    class="h-11 text-destructive hover:text-destructive"
                    @click="removeManual(selected.id)"
                >
                    Excluir lançamento
                </Button>
            </DialogContent>
        </Dialog>
    </div>
</template>
