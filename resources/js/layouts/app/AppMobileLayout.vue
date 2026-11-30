<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    CalendarDays,
    Eye,
    EyeOff,
    Home,
    Landmark,
    List,
    Settings,
} from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { usePrivacy } from '@/composables/usePrivacy';
import { dashboard } from '@/routes';
import { index as banks } from '@/routes/banks';
import { index as commitments } from '@/routes/commitments';
import { edit as settings } from '@/routes/profile';
import { index as transactions } from '@/routes/transactions';

type Tab = { title: string; href: string; icon: LucideIcon };

const tabs: Tab[] = [
    { title: 'Início', href: dashboard().url, icon: Home },
    { title: 'Transações', href: transactions().url, icon: List },
    { title: 'Compromissos', href: commitments().url, icon: CalendarDays },
    { title: 'Bancos', href: banks().url, icon: Landmark },
];

const { isCurrentOrParentUrl } = useCurrentUrl();
const { hidden, toggle } = usePrivacy();
</script>

<template>
    <div class="min-h-dvh bg-background text-foreground">
        <header
            class="sticky top-0 z-20 border-b border-border bg-background/95 backdrop-blur"
        >
            <div
                class="mx-auto flex h-14 w-full max-w-lg items-center justify-between px-4"
            >
                <Link
                    :href="dashboard()"
                    class="flex min-h-11 items-center gap-2 font-display text-lg font-bold"
                >
                    <AppLogoIcon class="size-6 fill-current text-primary" />
                    BuggCoin
                </Link>
                <div class="flex items-center">
                    <button
                        type="button"
                        class="flex size-11 items-center justify-center rounded-md text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                        :aria-pressed="hidden"
                        :aria-label="
                            hidden ? 'Mostrar valores' : 'Ocultar valores'
                        "
                        @click="toggle"
                    >
                        <EyeOff v-if="hidden" class="size-5" />
                        <Eye v-else class="size-5" />
                    </button>
                    <Link
                        :href="settings()"
                        class="flex size-11 items-center justify-center rounded-md text-muted-foreground transition-colors hover:text-foreground"
                        aria-label="Configurações"
                    >
                        <Settings class="size-5" />
                    </Link>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-lg px-4 pt-4 pb-28">
            <slot />
        </main>

        <nav
            class="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-card pb-[env(safe-area-inset-bottom)]"
            aria-label="Navegação principal"
        >
            <ul class="mx-auto grid h-[72px] max-w-lg grid-cols-4">
                <li v-for="tab in tabs" :key="tab.title">
                    <Link
                        :href="tab.href"
                        class="flex h-full flex-col items-center justify-center gap-1 text-[11px] font-medium transition-colors"
                        :class="
                            isCurrentOrParentUrl(tab.href)
                                ? 'text-primary'
                                : 'text-muted-foreground hover:text-foreground'
                        "
                        :aria-current="
                            isCurrentOrParentUrl(tab.href) ? 'page' : undefined
                        "
                    >
                        <component :is="tab.icon" class="size-5" />
                        {{ tab.title }}
                    </Link>
                </li>
            </ul>
        </nav>

        <Toaster />
    </div>
</template>
