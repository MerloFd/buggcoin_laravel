<script setup lang="ts">
import { Form, Head, router, usePoll } from '@inertiajs/vue3';
import { Info, Plus, RefreshCw } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store, sync, syncAll, update } from '@/routes/banks';

type Connection = {
    id: number;
    name: string;
    logoUrl: string | null;
    accounts: string;
    status: 'pending' | 'syncing' | 'synced' | 'error';
    lastError: string | null;
    syncEnabled: boolean;
    lastSyncedAt: string | null;
    lastSyncedHuman: string | null;
    consentDaysLeft: number | null;
    monthCount: number;
};

const props = defineProps<{ connections: Connection[] }>();

// What each failure code means for the user, and what to do about it.
const failures: Record<string, string> = {
    auth_failed: 'Credenciais do Pluggy recusadas. Confira o .env do servidor.',
    consent_expired:
        'A autorização do Meu Pluggy venceu. Renove no Meu Pluggy e sincronize.',
    rate_limited: 'O Pluggy pediu uma pausa. Tente de novo em alguns minutos.',
    provider_error: 'O Pluggy não respondeu. Tente de novo.',
};

const anySyncing = computed(() =>
    props.connections.some((connection) => connection.status === 'syncing'),
);
const anyEnabled = computed(() =>
    props.connections.some((connection) => connection.syncEnabled),
);

// While a sync runs, refresh only the list until every job finishes.
const { start, stop } = usePoll(
    2000,
    { only: ['connections'] },
    { autoStart: false },
);
watch(anySyncing, (syncing) => (syncing ? start() : stop()), {
    immediate: true,
});

const dialogOpen = ref(false);

function initials(name: string): string {
    // "Banco 1" → "B1", "Banco Alfa" → "BA", same as the transaction list.
    return name
        .trim()
        .split(/\s+/)
        .map((word) => word[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

function statusLine(connection: Connection): { text: string; tone: string } {
    if (connection.status === 'syncing') {
        return { text: 'Sincronizando…', tone: 'text-muted-foreground' };
    }

    if (connection.status === 'error') {
        return {
            text:
                failures[connection.lastError ?? ''] ?? failures.provider_error,
            tone: 'text-destructive',
        };
    }

    if (connection.status === 'pending' || !connection.lastSyncedHuman) {
        return {
            text: 'Ainda não sincronizado',
            tone: 'text-muted-foreground',
        };
    }

    const partial =
        connection.lastError === 'partial'
            ? ' · algumas transações ficaram de fora'
            : '';

    return {
        text: `Atualizado ${connection.lastSyncedHuman} · ${connection.monthCount} transações no mês${partial}`,
        tone: partial ? 'text-amber' : 'text-income',
    };
}

function consentWarning(connection: Connection): string | null {
    const days = connection.consentDaysLeft;

    if (days === null || days > 30) {
        return null;
    }

    return days <= 0
        ? 'Autorização do Meu Pluggy vencida'
        : `Autorização do Meu Pluggy vence em ${days} ${days === 1 ? 'dia' : 'dias'}`;
}

function toggleSync(connection: Connection): void {
    router.patch(
        update(connection.id).url,
        { sync_enabled: !connection.syncEnabled },
        { preserveScroll: true, only: ['connections'] },
    );
}
</script>

<template>
    <Head title="Bancos" />

    <div class="flex flex-col gap-4 lg:mx-auto lg:max-w-3xl">
        <h1
            class="flex h-11 items-center font-display text-[22px] font-semibold"
        >
            Bancos
        </h1>

        <p class="text-sm leading-5 text-muted-foreground">
            Suas contas conectadas pelo Open Finance via Meu Pluggy. As
            transações entram sozinhas; o lançamento manual continua disponível.
        </p>

        <div
            v-if="connections.length === 0"
            class="rounded-md border border-border bg-card px-6 py-10 text-center"
        >
            <p class="font-medium">Nenhum banco conectado</p>
            <p class="mt-1 text-sm text-muted-foreground">
                Conecte seu primeiro banco para as transações entrarem sozinhas.
            </p>
        </div>

        <article
            v-for="connection in connections"
            :key="connection.id"
            class="flex flex-col gap-3 rounded-md border border-border bg-card p-4"
        >
            <div class="flex items-center gap-3">
                <img
                    v-if="connection.logoUrl"
                    :src="connection.logoUrl"
                    alt=""
                    class="size-10 rounded-md bg-secondary object-contain p-1"
                />
                <div
                    v-else
                    class="flex size-10 shrink-0 items-center justify-center rounded-md bg-secondary font-display text-sm font-semibold text-primary"
                    aria-hidden="true"
                >
                    {{ initials(connection.name) }}
                </div>
                <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                    <h2 class="truncate text-[15px] font-medium">
                        {{ connection.name }}
                    </h2>
                    <span class="text-xs text-muted-foreground">{{
                        connection.accounts
                    }}</span>
                </div>
                <label
                    class="flex min-h-11 cursor-pointer items-center gap-2 text-xs text-muted-foreground"
                >
                    Sync
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="connection.syncEnabled"
                        :aria-label="`Sincronização do ${connection.name}`"
                        class="relative h-6 w-11 rounded-sm border border-border transition-colors focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        :class="
                            connection.syncEnabled ? 'bg-primary' : 'bg-muted'
                        "
                        @click="toggleSync(connection)"
                    >
                        <span
                            class="absolute top-0.5 left-0.5 size-[18px] rounded-xs bg-foreground transition-transform duration-200 motion-reduce:transition-none"
                            :class="{
                                'translate-x-5 bg-primary-foreground':
                                    connection.syncEnabled,
                            }"
                        />
                    </button>
                </label>
            </div>

            <p
                class="flex items-center gap-1.5 text-xs"
                :class="statusLine(connection).tone"
                aria-live="polite"
            >
                <Spinner
                    v-if="connection.status === 'syncing'"
                    class="size-3"
                />
                <span
                    v-else
                    class="size-2 shrink-0 rounded-sm bg-current"
                    aria-hidden="true"
                />
                {{ statusLine(connection).text }}
            </p>

            <p
                v-if="consentWarning(connection)"
                class="flex items-center gap-1.5 text-xs text-amber"
            >
                <span
                    class="size-2 shrink-0 rounded-sm bg-current"
                    aria-hidden="true"
                />
                {{ consentWarning(connection) }}
            </p>

            <Form
                v-if="connection.syncEnabled && connection.status !== 'syncing'"
                v-bind="sync.form(connection.id)"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    variant="outline"
                    class="h-11 w-full"
                    :disabled="processing"
                >
                    <RefreshCw /> Sincronizar este banco
                </Button>
            </Form>
        </article>

        <Form
            v-if="connections.length > 0"
            v-bind="syncAll.form()"
            :options="{ preserveScroll: true }"
            v-slot="{ processing }"
        >
            <Button
                type="submit"
                class="h-12 w-full text-[15px]"
                :disabled="processing || anySyncing || !anyEnabled"
            >
                <Spinner v-if="processing || anySyncing" />
                <RefreshCw v-else />
                {{ anySyncing ? 'Sincronizando…' : 'Sincronizar agora' }}
            </Button>
        </Form>

        <div class="flex gap-2.5 rounded-md bg-secondary p-3">
            <Info
                class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                aria-hidden="true"
            />
            <p class="text-[13px] leading-[19px] text-muted-foreground">
                O Open Finance não é instantâneo: uma compra pode levar algumas
                horas para aparecer.
            </p>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogTrigger as-child>
                <Button variant="ghost" class="h-11 text-primary">
                    <Plus /> Adicionar banco
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Adicionar banco</DialogTitle>
                    <DialogDescription>
                        Cole o item ID do banco, que aparece no painel do Pluggy
                        depois de conectar pelo Meu Pluggy.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    v-bind="store.form()"
                    class="flex flex-col gap-4"
                    reset-on-success
                    v-slot="{ errors, processing }"
                    @success="dialogOpen = false"
                >
                    <div class="grid gap-2">
                        <Label for="item_id">Item ID</Label>
                        <Input
                            id="item_id"
                            name="item_id"
                            placeholder="d0f8a8c0-e8e3-41e9-b210-d663bd873d93"
                            autocomplete="off"
                            spellcheck="false"
                            class="font-mono"
                            required
                        />
                        <InputError :message="errors.item_id" />
                    </div>
                    <Button type="submit" class="h-11" :disabled="processing">
                        <Spinner v-if="processing" />
                        Conectar
                    </Button>
                </Form>
            </DialogContent>
        </Dialog>
    </div>
</template>
