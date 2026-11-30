<script setup lang="ts">
import { computed } from 'vue';
import { usePrivacy } from '@/composables/usePrivacy';
import type { Direction } from '@/lib/money';
import { formatMoney } from '@/lib/money';

const props = defineProps<{
    cents: number;
    direction?: Direction;
}>();

const { hidden } = usePrivacy();
const text = computed(() => formatMoney(props.cents, props.direction));
</script>

<template>
    <span
        class="font-mono tabular-nums"
        :class="{ 'text-income': direction === 'in' && !hidden }"
    >
        <template v-if="hidden">
            <span aria-hidden="true">R$ ••••</span>
            <span class="sr-only">Valor oculto</span>
        </template>
        <template v-else>{{ text }}</template>
    </span>
</template>
