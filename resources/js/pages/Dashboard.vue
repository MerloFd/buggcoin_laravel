<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Landmark, List } from '@lucide/vue';
import { index as banks } from '@/routes/banks';
import { index as transactions } from '@/routes/transactions';
</script>

<template>
    <Head title="Início" />

    <div class="flex flex-col gap-4">
        <h1
            class="flex h-11 items-center font-display text-[22px] font-semibold"
        >
            Início
        </h1>
        <div
            class="flex flex-col gap-2 rounded-md border border-border bg-card p-4"
        >
            <p
                class="text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
            >
                EM BREVE
            </p>
            <p class="font-medium">Quanto ainda dá para gastar no mês</p>
            <p class="text-sm text-muted-foreground">
                O resumo do mês chega na próxima etapa. Por enquanto, suas
                transações e bancos já estão aqui.
            </p>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <Link
                :href="transactions()"
                class="flex min-h-24 flex-col justify-between rounded-md border border-border bg-card p-4 transition-colors hover:bg-accent"
            >
                <List class="size-5 text-primary" aria-hidden="true" />
                <span class="font-medium">Transações</span>
            </Link>
            <Link
                :href="banks()"
                class="flex min-h-24 flex-col justify-between rounded-md border border-border bg-card p-4 transition-colors hover:bg-accent"
            >
                <Landmark class="size-5 text-primary" aria-hidden="true" />
                <span class="font-medium">Bancos</span>
            </Link>
        </div>
    </div>
</template>
