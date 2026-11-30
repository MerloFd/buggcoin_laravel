<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { CalendarDays } from '@lucide/vue';

setLayoutProps({ title: 'Compromissos', month: null });
</script>

<template>
    <Head title="Compromissos" />

    <div class="flex flex-col gap-4 lg:mx-auto lg:max-w-3xl">
        <div
            class="flex flex-col items-center gap-3 rounded-md border border-border bg-card px-6 py-10 text-center"
        >
            <CalendarDays
                class="size-6 text-muted-foreground"
                aria-hidden="true"
            />
            <p class="font-medium">Em breve</p>
            <p class="text-sm text-muted-foreground">
                A fatura aberta e as parcelas de cada mês vão aparecer aqui,
                para você saber quanto já está comprometido.
            </p>
        </div>
    </div>
</template>
