<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ArrowDownLeft, ArrowUpRight } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useShell } from '@/composables/useShell';
import { KNOWN_CATEGORIES } from '@/lib/categories';
import { store } from '@/routes/transactions';

const { entryOpen } = useShell();
const direction = ref<'out' | 'in'>('out');

// Today in the device's own calendar, as YYYY-MM-DD.
const today = computed(() => {
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
});

watch(entryOpen, (open) => {
    if (open) {
        direction.value = 'out';
    }
});
</script>

<template>
    <Dialog v-model:open="entryOpen">
        <DialogContent class="max-w-md">
            <DialogHeader>
                <DialogTitle>Novo lançamento</DialogTitle>
                <DialogDescription>
                    Para o que o banco ainda não trouxe, ou nunca vai trazer,
                    como dinheiro em espécie.
                </DialogDescription>
            </DialogHeader>

            <Form
                v-bind="store.form()"
                :options="{ preserveScroll: true }"
                class="flex flex-col gap-4"
                reset-on-success
                v-slot="{ errors, processing }"
                @success="entryOpen = false"
            >
                <input type="hidden" name="direction" :value="direction" />
                <div
                    class="grid grid-cols-2 gap-2"
                    role="radiogroup"
                    aria-label="Tipo de lançamento"
                >
                    <button
                        type="button"
                        role="radio"
                        :aria-checked="direction === 'out'"
                        class="flex h-11 items-center justify-center gap-2 rounded-md border text-sm font-medium transition-colors"
                        :class="
                            direction === 'out'
                                ? 'border-primary bg-secondary text-foreground'
                                : 'border-border text-muted-foreground hover:text-foreground'
                        "
                        @click="direction = 'out'"
                    >
                        <ArrowUpRight class="size-4" /> − Saída
                    </button>
                    <button
                        type="button"
                        role="radio"
                        :aria-checked="direction === 'in'"
                        class="flex h-11 items-center justify-center gap-2 rounded-md border text-sm font-medium transition-colors"
                        :class="
                            direction === 'in'
                                ? 'border-primary bg-secondary text-foreground'
                                : 'border-border text-muted-foreground hover:text-foreground'
                        "
                        @click="direction = 'in'"
                    >
                        <ArrowDownLeft class="size-4" /> + Entrada
                    </button>
                </div>

                <div class="grid gap-2">
                    <Label for="entry-amount">Valor</Label>
                    <div class="relative">
                        <span
                            class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground"
                            >R$</span
                        >
                        <Input
                            id="entry-amount"
                            name="amount"
                            inputmode="decimal"
                            autocomplete="off"
                            placeholder="0,00"
                            class="h-11 pl-10 font-mono text-base tabular-nums"
                            required
                        />
                    </div>
                    <InputError :message="errors.amount" />
                </div>

                <div class="grid gap-2">
                    <Label for="entry-description">Descrição</Label>
                    <Input
                        id="entry-description"
                        name="description"
                        placeholder="ex.: Barbeiro, feira, Pix para a Ana"
                        class="h-11"
                        maxlength="120"
                        required
                    />
                    <InputError :message="errors.description" />
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="grid gap-2">
                        <Label for="entry-category">Categoria</Label>
                        <Input
                            id="entry-category"
                            name="category"
                            list="entry-categories"
                            placeholder="Escolha ou digite"
                            class="h-11"
                            maxlength="60"
                        />
                        <datalist id="entry-categories">
                            <option
                                v-for="category in KNOWN_CATEGORIES"
                                :key="category"
                                :value="category"
                            />
                        </datalist>
                        <InputError :message="errors.category" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="entry-date">Data</Label>
                        <Input
                            id="entry-date"
                            name="occurred_on"
                            type="date"
                            :default-value="today"
                            class="h-11"
                            required
                        />
                        <InputError :message="errors.occurred_on" />
                    </div>
                </div>

                <Button type="submit" class="mt-1 h-11" :disabled="processing">
                    <Spinner v-if="processing" />
                    Salvar lançamento
                </Button>
            </Form>
        </DialogContent>
    </Dialog>
</template>
