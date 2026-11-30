<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- The BuggCoin beetle on a transparent background. Callers set the height;
         the width follows the drawing. In the dark theme a thin light outline
         keeps the black beetle visible without any box behind it. -->
    <img
        src="/images/logo-buggcoin.png"
        alt=""
        width="181"
        height="128"
        decoding="async"
        :class="className"
        v-bind="$attrs"
        class="w-auto shrink-0 object-contain dark:[filter:drop-shadow(0_0_0.6px_var(--foreground))_drop-shadow(0_0_0.6px_var(--foreground))]"
    />
</template>
