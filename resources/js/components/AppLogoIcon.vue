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
    <!-- The BuggCoin beetle is black: a light tile keeps it visible in the dark theme. -->
    <span
        :class="className"
        v-bind="$attrs"
        class="inline-flex shrink-0 items-center justify-center rounded-md bg-foreground p-[2px]"
    >
        <img
            src="/images/logo-buggcoin.png"
            alt=""
            class="size-full object-contain"
            width="256"
            height="256"
            decoding="async"
        />
    </span>
</template>
