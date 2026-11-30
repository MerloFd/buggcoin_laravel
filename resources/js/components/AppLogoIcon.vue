<script setup lang="ts">
import { Bug } from '@lucide/vue';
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
    <!-- The BuggCoin beetle, as a stroke icon until the logo file is added.
         fill-none wins over the fill-current that callers pass. -->
    <Bug
        :class="[className, 'fill-none']"
        v-bind="$attrs"
        stroke-width="1.75"
        aria-hidden="true"
    />
</template>
