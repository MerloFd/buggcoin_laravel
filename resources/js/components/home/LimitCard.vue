<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { Pencil, Target } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import Money from '@/components/Money.vue';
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
import { update } from '@/routes/budget';

const props = defineProps<{
    month: string;
    monthName: string;
    limitCents: number | null;
    spentCents: number;
    toPayCents: number;
    elapsedDays: number;
    daysInMonth: number;
}>();

const open = ref(false);

const pct = (cents: number): number =>
    props.limitCents ? Math.round((cents * 100) / props.limitCents) : 0;

const spentPct = computed(() => pct(props.spentCents));
const toPayPct = computed(() => pct(props.toPayCents));
const ideal = computed(() =>
    Math.round((props.elapsedDays * 100) / props.daysInMonth),
);
const leftCents = computed(() =>
    props.limitCents === null
        ? 0
        : props.limitCents - props.spentCents - props.toPayCents,
);

// Pace against the limit: spending compared with the share of the month gone.
const state = computed(() => {
    if (leftCents.value < 0) {
        return {
            label: 'Limite estourado',
            tone: 'text-expense',
            bar: 'bg-expense',
        };
    }

    if (spentPct.value <= ideal.value) {
        return {
            label: 'Dentro do ritmo',
            tone: 'text-income',
            bar: 'bg-primary',
        };
    }

    return { label: 'Acima do ritmo', tone: 'text-amber', bar: 'bg-amber' };
});

const initialAmount = computed(() =>
    props.limitCents === null
        ? ''
        : (props.limitCents / 100).toFixed(2).replace('.', ','),
);
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
        aria-label="Limite do mês"
    >
        <div class="flex items-center justify-between gap-2">
            <h2
                class="text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
            >
                LIMITE DE {{ monthName.toUpperCase() }}
            </h2>
            <div class="flex items-center gap-2">
                <span
                    v-if="limitCents !== null"
                    class="text-xs font-medium"
                    :class="state.tone"
                    >{{ state.label }}</span
                >
                <button
                    type="button"
                    class="flex size-9 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                    :aria-label="
                        limitCents === null
                            ? 'Definir limite do mês'
                            : 'Alterar limite do mês'
                    "
                    @click="open = true"
                >
                    <Pencil class="size-4" />
                </button>
            </div>
        </div>

        <template v-if="limitCents !== null">
            <div
                class="relative flex h-3 rounded-sm bg-muted"
                role="progressbar"
                :aria-valuenow="spentPct + toPayPct"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-valuetext="`${spentPct}% do limite gasto, mais ${toPayPct}% a pagar no mês, com ${ideal}% do mês decorrido. ${state.label}.`"
            >
                <div
                    class="h-full rounded-l-sm"
                    :class="state.bar"
                    :style="{ width: `${Math.min(spentPct, 100)}%` }"
                />
                <!-- Still to pay this month: forecast, also striped so it is not told by color alone. -->
                <div
                    class="h-full bg-forecast bg-[repeating-linear-gradient(135deg,transparent_0_4px,var(--card)_4px_6px)]"
                    :style="{
                        width: `${Math.max(0, Math.min(toPayPct, 100 - spentPct))}%`,
                    }"
                />
                <div
                    class="absolute -top-1 h-5 w-0.5 bg-foreground"
                    :style="{ left: `calc(${Math.min(ideal, 100)}% - 1px)` }"
                    aria-hidden="true"
                />
            </div>
            <p class="text-sm leading-5 text-muted-foreground">
                Gastou <Money :cents="spentCents" /> de
                <Money :cents="limitCents" />
                <template v-if="toPayCents > 0">
                    e ainda vai pagar <Money :cents="toPayCents" /></template
                >.
                <span class="font-medium text-foreground">
                    <template v-if="leftCents >= 0"
                        >Sobram <Money :cents="leftCents" />.</template
                    >
                    <template v-else
                        >Passou <Money :cents="-leftCents" /> do
                        limite.</template
                    >
                </span>
            </p>
        </template>

        <div v-else class="flex items-start gap-3">
            <Target
                class="mt-0.5 size-5 shrink-0 text-primary"
                aria-hidden="true"
            />
            <p class="text-sm leading-5 text-muted-foreground">
                Defina quanto quer gastar em {{ monthName }}. O app mostra o
                ritmo e quanto ainda sobra, contando o que já está para pagar.
            </p>
        </div>
        <Button
            v-if="limitCents === null"
            variant="outline"
            class="h-11"
            @click="open = true"
        >
            Definir limite do mês
        </Button>

        <Dialog v-model:open="open">
            <DialogContent class="max-w-sm">
                <DialogHeader>
                    <DialogTitle>Limite de {{ monthName }}</DialogTitle>
                    <DialogDescription>
                        Um valor fixo para o mês, independente do que entrar.
                        Deixe vazio para remover.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    v-bind="update.form()"
                    :options="{ preserveScroll: true }"
                    class="flex flex-col gap-4"
                    v-slot="{ errors, processing }"
                    @success="open = false"
                >
                    <input type="hidden" name="month" :value="month" />
                    <div class="grid gap-2">
                        <Label for="limit-amount">Limite</Label>
                        <div class="relative">
                            <span
                                class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-muted-foreground"
                                >R$</span
                            >
                            <Input
                                id="limit-amount"
                                name="amount"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="0,00"
                                :default-value="initialAmount"
                                class="h-11 pl-10 font-mono text-base tabular-nums"
                            />
                        </div>
                        <InputError :message="errors.amount" />
                    </div>
                    <Button type="submit" class="h-11" :disabled="processing">
                        <Spinner v-if="processing" />
                        Salvar limite
                    </Button>
                </Form>
            </DialogContent>
        </Dialog>
    </section>
</template>
