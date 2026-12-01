<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ArrowRightLeft, CopyCheck } from '@lucide/vue';
import { ref } from 'vue';
import Money from '@/components/Money.vue';
import { Button } from '@/components/ui/button';
import type { Direction } from '@/lib/money';
import { accept, reject } from '@/routes/reconciliations';

type Side = {
    id: number;
    description: string;
    date: string;
    amountCents: number;
    direction: Direction;
    account: string;
    source: 'pluggy' | 'manual';
};

export type Suggestion = {
    id: number;
    kind: 'duplicate' | 'transfer';
    a: Side;
    b: Side;
};

const props = defineProps<{ suggestion: Suggestion }>();

const busy = ref(false);

function answer(yes: boolean): void {
    const route = yes
        ? accept(props.suggestion.id)
        : reject(props.suggestion.id);

    router.post(
        route.url,
        {},
        {
            preserveScroll: true,
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
        },
    );
}

const copy = {
    duplicate: {
        title: 'Parece o mesmo lançamento',
        text: 'Você lançou à mão e o banco trouxe uma compra parecida. Se for a mesma, vale a do banco e a sua sai dos totais.',
        yes: 'É o mesmo',
        no: 'São diferentes',
    },
    transfer: {
        title: 'Parece uma transferência entre suas contas',
        text: 'Saiu de uma conta e entrou na outra o mesmo valor. Se for transferência, as duas saem dos totais: não é gasto nem renda.',
        yes: 'É transferência',
        no: 'Não é',
    },
};
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-md border border-primary/40 bg-card p-4"
        :aria-label="copy[suggestion.kind].title"
        :data-test="`reconciliation-${suggestion.kind}`"
    >
        <div class="flex items-start gap-3">
            <component
                :is="
                    suggestion.kind === 'duplicate' ? CopyCheck : ArrowRightLeft
                "
                class="mt-0.5 size-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <div class="flex flex-col gap-1">
                <h2 class="text-sm font-medium">
                    {{ copy[suggestion.kind].title }}
                </h2>
                <p class="text-[13px] leading-5 text-muted-foreground">
                    {{ copy[suggestion.kind].text }}
                </p>
            </div>
        </div>

        <ul class="grid gap-2 sm:grid-cols-2">
            <li
                v-for="side in [suggestion.a, suggestion.b]"
                :key="side.id"
                class="flex items-center justify-between gap-3 rounded-sm border border-border px-3 py-2"
            >
                <div class="flex min-w-0 flex-col">
                    <span class="truncate text-sm">{{ side.description }}</span>
                    <span class="text-xs text-muted-foreground">
                        {{ side.date }} ·
                        {{ side.source === 'manual' ? 'Manual' : side.account }}
                    </span>
                </div>
                <Money
                    :cents="side.amountCents"
                    :direction="side.direction"
                    class="shrink-0 text-sm font-medium"
                />
            </li>
        </ul>

        <div class="grid grid-cols-2 gap-2">
            <Button class="h-11" :disabled="busy" @click="answer(true)">
                {{ copy[suggestion.kind].yes }}
            </Button>
            <Button
                variant="outline"
                class="h-11"
                :disabled="busy"
                @click="answer(false)"
            >
                {{ copy[suggestion.kind].no }}
            </Button>
        </div>
    </section>
</template>
