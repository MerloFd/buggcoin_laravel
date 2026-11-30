<script setup lang="ts">
import { computed } from 'vue';
import { usePrivacy } from '@/composables/usePrivacy';
import { formatMoney } from '@/lib/money';

type Day = {
    day: number;
    outCents: number;
    inCents: number;
    cumulativeCents: number;
    previousCumulativeCents: number | null;
};

const props = defineProps<{
    days: Day[];
    elapsedDays: number;
    isCurrent: boolean;
}>();

const { hidden } = usePrivacy();

// Drawing area in viewBox units; the SVG scales to the card width.
const W = 340;
const H = 150;
const PAD_TOP = 8;
const PAD_BOTTOM = 18;
const plotH = H - PAD_TOP - PAD_BOTTOM;

const step = computed(() => W / props.days.length);
const shown = computed(() =>
    props.days.filter((d) => !props.isCurrent || d.day <= props.elapsedDays),
);

const maxCumulative = computed(() =>
    Math.max(
        1,
        ...props.days.map((d) =>
            Math.max(
                d.day <= props.elapsedDays || !props.isCurrent
                    ? d.cumulativeCents
                    : 0,
                d.previousCumulativeCents ?? 0,
            ),
        ),
    ),
);
const maxDaily = computed(() =>
    Math.max(1, ...shown.value.map((d) => d.outCents)),
);

const x = (day: number): number => (day - 0.5) * step.value;
const y = (cents: number): number =>
    PAD_TOP + plotH - (cents / maxCumulative.value) * plotH;

function path(points: [number, number][]): string {
    return points
        .map(
            ([px, py], i) =>
                `${i === 0 ? 'M' : 'L'}${px.toFixed(1)},${py.toFixed(1)}`,
        )
        .join(' ');
}

const currentLine = computed(() =>
    path(shown.value.map((d) => [x(d.day), y(d.cumulativeCents)])),
);
const previousLine = computed(() =>
    path(
        props.days
            .filter((d) => d.previousCumulativeCents !== null)
            .map((d) => [x(d.day), y(d.previousCumulativeCents ?? 0)]),
    ),
);

// Daily spending as low bars at the bottom, on their own scale (35% of the height).
const bars = computed(() =>
    shown.value
        .filter((d) => d.outCents > 0)
        .map((d) => {
            const height = Math.max(
                2,
                (d.outCents / maxDaily.value) * plotH * 0.35,
            );

            return {
                day: d.day,
                x: x(d.day) - step.value * 0.3,
                y: PAD_TOP + plotH - height,
                width: step.value * 0.6,
                height,
            };
        }),
);

const last = computed(() => shown.value.at(-1));
const ticks = computed(() =>
    [1, 10, 20, props.days.length].filter(
        (day, i, all) => all.indexOf(day) === i,
    ),
);

const summary = computed(() => {
    const d = last.value;

    if (!d || hidden.value) {
        return 'Gráfico do gasto acumulado no mês.';
    }

    const previous =
        d.previousCumulativeCents !== null
            ? `, contra ${formatMoney(d.previousCumulativeCents)} no mesmo dia do mês anterior`
            : '';

    return `Gasto acumulado até o dia ${d.day}: ${formatMoney(d.cumulativeCents)}${previous}.`;
});
</script>

<template>
    <figure class="flex flex-col gap-2">
        <svg
            :viewBox="`0 0 ${W} ${H}`"
            class="h-auto w-full"
            role="img"
            :aria-label="summary"
        >
            <line
                :x1="0"
                :x2="W"
                :y1="PAD_TOP + plotH"
                :y2="PAD_TOP + plotH"
                class="stroke-border"
                stroke-width="1"
            />
            <rect
                v-for="bar in bars"
                :key="bar.day"
                :x="bar.x"
                :y="bar.y"
                :width="bar.width"
                :height="bar.height"
                rx="1"
                class="fill-primary/30"
            />
            <path
                v-if="previousLine"
                :d="previousLine"
                fill="none"
                class="stroke-forecast"
                stroke-width="1.5"
                stroke-dasharray="4 3"
            />
            <path
                v-if="currentLine"
                :d="currentLine"
                fill="none"
                class="stroke-primary"
                stroke-width="2.25"
                stroke-linejoin="round"
                stroke-linecap="round"
            />
            <circle
                v-if="last"
                :cx="x(last.day)"
                :cy="y(last.cumulativeCents)"
                r="3.5"
                class="fill-primary"
            />
            <text
                v-for="day in ticks"
                :key="day"
                :x="x(day)"
                :y="H - 4"
                text-anchor="middle"
                class="fill-muted-foreground text-[9px]"
            >
                {{ day }}
            </text>
        </svg>
        <figcaption
            class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground"
        >
            <span class="flex items-center gap-1.5">
                <span class="h-0.5 w-4 bg-primary" aria-hidden="true" />
                Este mês
            </span>
            <span class="flex items-center gap-1.5">
                <span
                    class="h-0 w-4 border-t-[1.5px] border-dashed border-forecast"
                    aria-hidden="true"
                />
                Mês anterior
            </span>
            <span class="flex items-center gap-1.5">
                <span
                    class="size-2.5 rounded-xs bg-primary/30"
                    aria-hidden="true"
                />
                Gasto do dia
            </span>
        </figcaption>
    </figure>
</template>
