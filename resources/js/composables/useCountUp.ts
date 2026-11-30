import type { Ref } from 'vue';
import { onMounted, ref, watch } from 'vue';

const DURATION_MS = 250;

/**
 * Counts up to a value when it changes (Movimento: 150–250 ms). With
 * prefers-reduced-motion the value is shown at once.
 */
export function useCountUp(target: () => number): Ref<number> {
    const value = ref(target());

    function animate(to: number): void {
        const reduce =
            typeof window === 'undefined' ||
            window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        if (reduce) {
            value.value = to;

            return;
        }

        const from = value.value === to ? 0 : value.value;
        const start = performance.now();

        const step = (now: number): void => {
            const progress = Math.min((now - start) / DURATION_MS, 1);
            const eased = 1 - (1 - progress) ** 3;
            value.value = Math.round(from + (to - from) * eased);

            if (progress < 1) {
                requestAnimationFrame(step);
            }
        };

        requestAnimationFrame(step);
    }

    onMounted(() => animate(target()));
    watch(target, (to) => animate(to));

    return value;
}
