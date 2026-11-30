<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { CalendarDays } from '@lucide/vue';
</script>

<template>
    <Head title="Compromissos" />

    <div class="flex flex-col gap-4 lg:mx-auto lg:max-w-3xl">
        <h1
            class="flex h-11 items-center font-display text-[22px] font-semibold"
        >
            Compromissos
        </h1>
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
