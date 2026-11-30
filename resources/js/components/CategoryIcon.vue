<script setup lang="ts">
import { computed } from 'vue';
import { categoryStyle } from '@/lib/categories';

const props = withDefaults(
    defineProps<{ category: string | null; size?: 'sm' | 'md' }>(),
    { size: 'md' },
);

const style = computed(() => categoryStyle(props.category));
</script>

<template>
    <span
        class="flex shrink-0 items-center justify-center rounded-md bg-secondary"
        :class="size === 'sm' ? 'size-7' : 'size-9'"
        aria-hidden="true"
    >
        <component
            :is="style.icon"
            :class="size === 'sm' ? 'size-3.5' : 'size-4'"
            :style="{ color: style.color }"
        />
    </span>
</template>
