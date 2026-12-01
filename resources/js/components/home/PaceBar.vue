<script setup lang="ts">
import { computed } from 'vue';
import Money from '@/components/Money.vue';

const props = defineProps<{
    spentCents: number;
    referenceCents: number;
    elapsedDays: number;
    daysInMonth: number;
    previousMonthName: string;
}>();

// Share of last month's whole spending already used, against the share of the month gone.
const used = computed(() =>
    Math.round((props.spentCents * 100) / props.referenceCents),
);
const ideal = computed(() =>
    Math.round((props.elapsedDays * 100) / props.daysInMonth),
);
const state = computed(() => {
    if (used.value <= ideal.value) {
        return {
            label: 'Dentro do ritmo',
            tone: 'text-income',
            bar: 'bg-primary',
        };
    }

    if (used.value <= ideal.value + 10) {
        return {
            label: 'Um pouco acima do ritmo',
            tone: 'text-amber',
            bar: 'bg-amber',
        };
    }

    return { label: 'Acima do ritmo', tone: 'text-expense', bar: 'bg-expense' };
});
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
        aria-label="Ritmo de gasto"
    >
        <div class="flex items-baseline justify-between gap-2">
            <h2
                class="text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
            >
                RITMO DE GASTO
            </h2>
            <span class="text-xs font-medium" :class="state.tone">{{
                state.label
            }}</span>
        </div>

        <div
            class="relative h-3 rounded-sm bg-muted"
            role="progressbar"
            :aria-valuenow="used"
            aria-valuemin="0"
            aria-valuemax="100"
            :aria-valuetext="`${used}% do gasto de ${previousMonthName}, com ${ideal}% deste mês já decorrido. ${state.label}.`"
        >
            <div
                class="h-full rounded-sm transition-[width] duration-200 motion-reduce:transition-none"
                :class="state.bar"
                :style="{ width: `${Math.min(used, 100)}%` }"
            />
            <!-- Where spending would be if it followed last month's pace. -->
            <div
                class="absolute -top-1 h-5 w-0.5 bg-foreground"
                :style="{ left: `calc(${ideal}% - 1px)` }"
                aria-hidden="true"
            />
        </div>

        <p class="text-sm leading-5 text-muted-foreground">
            Você já gastou
            <span class="font-medium text-foreground">{{ used }}%</span> do que
            gastou em {{ previousMonthName }} (<Money
                :cents="referenceCents"
            />), com
            <span class="font-medium text-foreground">{{ ideal }}%</span> deste
            mês já decorrido.
        </p>
    </section>
</template>
