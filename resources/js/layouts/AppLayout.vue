<script setup lang="ts">
import type { PageHeader } from '@/composables/useShell';
import AppMobileLayout from '@/layouts/app/AppMobileLayout.vue';
import type { BreadcrumbItem } from '@/types';

// Pages fill the header with setLayoutProps({ title, month }). Breadcrumbs stay in
// the signature for the settings pages; navigation is the sidebar / bottom bar.
defineProps<
    PageHeader & {
        breadcrumbs?: BreadcrumbItem[];
    }
>();
</script>

<template>
    <AppMobileLayout :title="title" :month="month">
        <slot />
    </AppMobileLayout>
</template>
