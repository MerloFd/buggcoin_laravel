<script setup lang="ts">
import AppMobileLayout from '@/layouts/app/AppMobileLayout.vue';
import type { BreadcrumbItem } from '@/types';

// Breadcrumbs are kept in the signature for the settings pages; the mobile layout
// navigates with the bottom bar instead.
defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();
</script>

<template>
    <AppMobileLayout>
        <slot />
    </AppMobileLayout>
</template>
