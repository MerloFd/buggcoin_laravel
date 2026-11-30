<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';

withDefaults(defineProps<{ size?: 'sm' | 'md' | 'lg' }>(), { size: 'md' });

// Wordmark as tall as the drawing, almost touching it.
const sizes = {
    sm: { image: 'h-10', text: 'text-[30px]' },
    md: { image: 'h-12', text: 'text-[36px]' },
    lg: { image: 'h-20', text: 'text-[58px]' },
} as const;
</script>

<template>
    <span class="inline-flex items-center gap-1">
        <AppLogoIcon :class="sizes[size].image" />
        <span
            class="font-display leading-none font-bold tracking-tight"
            :class="sizes[size].text"
            >BuggCoin</span
        >
    </span>
</template>
