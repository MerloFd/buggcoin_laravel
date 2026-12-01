<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    CalendarDays,
    Eye,
    Home,
    Landmark,
    List,
    Moon,
    Palette,
    Plus,
    RefreshCw,
    Search,
    Settings,
} from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, ref, watch } from 'vue';
import CategoryIcon from '@/components/CategoryIcon.vue';
import Money from '@/components/Money.vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import { useAppearance } from '@/composables/useAppearance';
import { usePrivacy } from '@/composables/usePrivacy';
import { useShell } from '@/composables/useShell';
import type { Direction } from '@/lib/money';
import { dashboard, search as searchRoute } from '@/routes';
import { edit as appearance } from '@/routes/appearance';
import { index as banks, syncAll } from '@/routes/banks';
import { index as commitments } from '@/routes/commitments';
import { edit as profile } from '@/routes/profile';
import { index as transactions } from '@/routes/transactions';

type Command = {
    id: string;
    group: string;
    label: string;
    icon: LucideIcon;
    run: () => void;
};

type Result = {
    id: number;
    description: string;
    category: string | null;
    date: string;
    month: string;
    direction: Direction;
    amountCents: number;
};

const { paletteOpen, openEntry } = useShell();
const { toggle: togglePrivacy } = usePrivacy();
const { resolvedAppearance, updateAppearance } = useAppearance();

const term = ref('');
const results = ref<Result[]>([]);
const active = ref(0);

const go = (href: string) => () => router.visit(href);

const commands: Command[] = [
    {
        id: 'home',
        group: 'Ir para',
        label: 'Início',
        icon: Home,
        run: go(dashboard().url),
    },
    {
        id: 'tx',
        group: 'Ir para',
        label: 'Transações',
        icon: List,
        run: go(transactions().url),
    },
    {
        id: 'com',
        group: 'Ir para',
        label: 'Compromissos',
        icon: CalendarDays,
        run: go(commitments().url),
    },
    {
        id: 'banks',
        group: 'Ir para',
        label: 'Bancos',
        icon: Landmark,
        run: go(banks().url),
    },
    {
        id: 'profile',
        group: 'Ir para',
        label: 'Configurações',
        icon: Settings,
        run: go(profile().url),
    },
    {
        id: 'look',
        group: 'Ir para',
        label: 'Aparência',
        icon: Palette,
        run: go(appearance().url),
    },
    {
        id: 'new',
        group: 'Ações',
        label: 'Novo lançamento',
        icon: Plus,
        run: openEntry,
    },
    {
        id: 'sync',
        group: 'Ações',
        label: 'Sincronizar agora',
        icon: RefreshCw,
        run: () => router.post(syncAll().url),
    },
    {
        id: 'theme',
        group: 'Ações',
        label: 'Alternar tema claro/escuro',
        icon: Moon,
        run: () =>
            updateAppearance(
                resolvedAppearance.value === 'dark' ? 'light' : 'dark',
            ),
    },
    {
        id: 'privacy',
        group: 'Ações',
        label: 'Mostrar ou ocultar valores',
        icon: Eye,
        run: togglePrivacy,
    },
];

const visibleCommands = computed(() => {
    const q = term.value.trim().toLowerCase();

    return q === ''
        ? commands
        : commands.filter((command) => command.label.toLowerCase().includes(q));
});

// One flat list for keyboard navigation: commands, then the search action, then matches.
type Entry =
    | { kind: 'command'; command: Command }
    | { kind: 'search'; term: string }
    | { kind: 'result'; result: Result };

const entries = computed<Entry[]>(() => {
    const list: Entry[] = visibleCommands.value.map((command) => ({
        kind: 'command',
        command,
    }));
    const q = term.value.trim();

    if (q.length >= 2) {
        list.push({ kind: 'search', term: q });
        results.value.forEach((result) =>
            list.push({ kind: 'result', result }),
        );
    }

    return list;
});

const fetchResults = useDebounceFn(async (q: string) => {
    if (q.length < 2) {
        results.value = [];

        return;
    }

    try {
        const response = await fetch(searchRoute({ query: { q } }).url, {
            headers: { Accept: 'application/json' },
        });
        const data = (await response.json()) as { results: Result[] };

        if (term.value.trim() === q) {
            results.value = data.results;
        }
    } catch {
        results.value = [];
    }
}, 200);

watch(term, (value) => {
    active.value = 0;
    void fetchResults(value.trim());
});

watch(paletteOpen, (open) => {
    if (open) {
        term.value = '';
        results.value = [];
        active.value = 0;
    }
});

function choose(entry: Entry | undefined): void {
    if (!entry) {
        return;
    }

    paletteOpen.value = false;

    if (entry.kind === 'command') {
        entry.command.run();
    } else if (entry.kind === 'search') {
        router.visit(transactions({ query: { q: entry.term } }).url);
    } else {
        router.visit(
            transactions({
                query: {
                    month: entry.result.month,
                    q: entry.result.description,
                },
            }).url,
        );
    }
}

function onKeydown(event: KeyboardEvent): void {
    const count = entries.value.length;

    if (event.key === 'ArrowDown' && count) {
        event.preventDefault();
        active.value = (active.value + 1) % count;
    } else if (event.key === 'ArrowUp' && count) {
        event.preventDefault();
        active.value = (active.value - 1 + count) % count;
    } else if (event.key === 'Enter') {
        event.preventDefault();
        choose(entries.value[active.value]);
    }
}
</script>

<template>
    <Dialog v-model:open="paletteOpen">
        <DialogContent class="max-w-xl gap-0 overflow-hidden p-0">
            <DialogTitle class="sr-only">Buscar e navegar</DialogTitle>
            <div class="flex items-center gap-2 border-b border-border px-4">
                <Search
                    class="size-4 shrink-0 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    v-model="term"
                    type="text"
                    role="combobox"
                    aria-expanded="true"
                    aria-controls="palette-list"
                    :aria-activedescendant="`palette-${active}`"
                    aria-label="Buscar telas, ações ou transações"
                    placeholder="Buscar telas, ações ou transações…"
                    class="h-14 w-full bg-transparent text-[15px] placeholder:text-muted-foreground focus:outline-none"
                    autofocus
                    @keydown="onKeydown"
                />
            </div>

            <ul
                id="palette-list"
                role="listbox"
                class="max-h-[60vh] overflow-y-auto p-2"
                aria-label="Resultados"
            >
                <template v-for="(entry, index) in entries" :key="index">
                    <li
                        v-if="
                            entry.kind === 'command' &&
                            (index === 0 ||
                                entries[index - 1].kind !== 'command' ||
                                (
                                    entries[index - 1] as {
                                        kind: 'command';
                                        command: Command;
                                    }
                                ).command.group !== entry.command.group)
                        "
                        class="px-3 pt-2 pb-1 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                        role="presentation"
                    >
                        {{ entry.command.group.toUpperCase() }}
                    </li>
                    <li
                        v-if="
                            entry.kind === 'result' &&
                            entries[index - 1]?.kind === 'search'
                        "
                        class="px-3 pt-2 pb-1 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                        role="presentation"
                    >
                        TRANSAÇÕES
                    </li>
                    <li
                        :id="`palette-${index}`"
                        role="option"
                        :aria-selected="index === active"
                        class="flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-3 py-2 text-sm"
                        :class="
                            index === active
                                ? 'bg-accent text-accent-foreground'
                                : ''
                        "
                        @mousemove="active = index"
                        @click="choose(entry)"
                    >
                        <template v-if="entry.kind === 'command'">
                            <component
                                :is="entry.command.icon"
                                class="size-4 text-muted-foreground"
                                aria-hidden="true"
                            />
                            {{ entry.command.label }}
                        </template>
                        <template v-else-if="entry.kind === 'search'">
                            <Search
                                class="size-4 text-primary"
                                aria-hidden="true"
                            />
                            Buscar “{{ entry.term }}” nas transações
                        </template>
                        <template v-else>
                            <CategoryIcon
                                :category="entry.result.category"
                                size="sm"
                            />
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span class="truncate">{{
                                    entry.result.description
                                }}</span>
                                <span class="text-xs text-muted-foreground">{{
                                    entry.result.date
                                }}</span>
                            </span>
                            <Money
                                :cents="entry.result.amountCents"
                                :direction="entry.result.direction"
                                class="text-sm"
                            />
                        </template>
                    </li>
                </template>
                <li
                    v-if="entries.length === 0"
                    class="px-3 py-6 text-center text-sm text-muted-foreground"
                >
                    Nada encontrado.
                </li>
            </ul>

            <div
                class="flex gap-4 border-t border-border px-4 py-2 text-[11px] text-muted-foreground"
            >
                <span><kbd class="font-mono">↑↓</kbd> navegar</span>
                <span><kbd class="font-mono">Enter</kbd> abrir</span>
                <span><kbd class="font-mono">Esc</kbd> fechar</span>
            </div>
        </DialogContent>
    </Dialog>
</template>
