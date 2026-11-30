<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    CalendarDays,
    CreditCard,
    Eye,
    EyeOff,
    Home,
    Landmark,
    List,
    LogOut,
    Settings,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Money from '@/components/Money.vue';
import { Toaster } from '@/components/ui/sonner';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { usePrivacy } from '@/composables/usePrivacy';
import { dashboard, logout } from '@/routes';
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

const page = usePage();
const accounts = computed(() => page.props.accounts ?? []);
const user = computed(() => page.props.auth.user);

const { isCurrentOrParentUrl } = useCurrentUrl();
const { hidden, toggle } = usePrivacy();
</script>

<template>
    <div class="min-h-dvh bg-background text-foreground">
        <!-- Desktop: fixed sidebar with navigation and every account's balance. -->
        <aside
            class="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-border bg-card lg:flex"
            aria-label="Menu lateral"
        >
            <div class="flex h-16 items-center justify-between gap-2 px-4">
                <Link
                    :href="dashboard()"
                    class="flex min-h-11 items-center gap-2.5 font-display text-lg font-bold"
                >
                    <AppLogoIcon class="size-9" />
                    BuggCoin
                </Link>
                <button
                    type="button"
                    class="flex size-10 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                    :aria-pressed="hidden"
                    :aria-label="hidden ? 'Mostrar valores' : 'Ocultar valores'"
                    @click="toggle"
                >
                    <EyeOff v-if="hidden" class="size-[18px]" />
                    <Eye v-else class="size-[18px]" />
                </button>
            </div>

            <nav class="px-3 pt-2" aria-label="Navegação lateral">
                <ul class="flex flex-col gap-0.5">
                    <li v-for="tab in tabs" :key="tab.title">
                        <Link
                            :href="tab.href"
                            class="flex h-10 items-center gap-3 rounded-md px-3 text-sm font-medium transition-colors"
                            :class="
                                isCurrentOrParentUrl(tab.href)
                                    ? 'bg-secondary text-foreground'
                                    : 'text-muted-foreground hover:bg-accent hover:text-foreground'
                            "
                            :aria-current="
                                isCurrentOrParentUrl(tab.href)
                                    ? 'page'
                                    : undefined
                            "
                        >
                            <component
                                :is="tab.icon"
                                class="size-[18px]"
                                :class="{
                                    'text-primary': isCurrentOrParentUrl(
                                        tab.href,
                                    ),
                                }"
                            />
                            {{ tab.title }}
                        </Link>
                    </li>
                </ul>
            </nav>

            <section
                v-if="accounts.length"
                class="mt-6 min-h-0 flex-1 overflow-y-auto px-3"
                aria-label="Contas"
            >
                <h2
                    class="px-3 pb-2 text-[11px] font-medium tracking-[0.08em] text-muted-foreground"
                >
                    CONTAS
                </h2>
                <ul class="flex flex-col gap-0.5">
                    <li
                        v-for="account in accounts"
                        :key="account.id"
                        class="flex items-center gap-3 rounded-md px-3 py-2"
                    >
                        <CreditCard
                            v-if="account.type === 'credit_card'"
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Wallet
                            v-else
                            class="size-4 shrink-0 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <div class="flex min-w-0 flex-1 flex-col">
                            <span class="truncate text-[13px]">{{
                                account.name
                            }}</span>
                            <span
                                class="truncate text-[11px] text-muted-foreground"
                                >{{ account.bank }}</span
                            >
                        </div>
                        <Money
                            :cents="account.balanceCents"
                            class="text-[13px]"
                            :class="{
                                'text-muted-foreground':
                                    account.type === 'credit_card',
                            }"
                        />
                    </li>
                </ul>
                <p class="px-3 pt-1 text-[11px] text-muted-foreground">
                    No cartão, o valor é a fatura em aberto.
                </p>
            </section>
            <div v-else class="flex-1" />

            <div class="flex flex-col gap-0.5 border-t border-border p-3">
                <Link
                    :href="settings()"
                    class="flex h-10 items-center gap-3 rounded-md px-3 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                >
                    <Settings class="size-[18px]" />
                    Configurações
                </Link>
                <Link
                    :href="logout()"
                    as="button"
                    class="flex h-10 w-full items-center gap-3 rounded-md px-3 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                >
                    <LogOut class="size-[18px]" />
                    Sair
                    <span
                        v-if="user"
                        class="ml-auto truncate text-[11px] text-muted-foreground"
                        >{{ user.name }}</span
                    >
                </Link>
            </div>
        </aside>

        <!-- Mobile: top bar. -->
        <header
            class="sticky top-0 z-20 border-b border-border bg-background/95 backdrop-blur lg:hidden"
        >
            <div
                class="mx-auto flex h-14 w-full max-w-lg items-center justify-between px-4"
            >
                <Link
                    :href="dashboard()"
                    class="flex min-h-11 items-center gap-2 font-display text-lg font-bold"
                >
                    <AppLogoIcon class="size-10" />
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

        <main
            class="mx-auto w-full max-w-lg px-4 pt-4 pb-28 lg:ml-64 lg:w-auto lg:max-w-none lg:px-10 lg:pt-8 lg:pb-12"
        >
            <div class="lg:mx-auto lg:max-w-6xl">
                <slot />
            </div>
        </main>

        <!-- Mobile: bottom navigation. -->
        <nav
            class="fixed inset-x-0 bottom-0 z-20 border-t border-border bg-card pb-[env(safe-area-inset-bottom)] lg:hidden"
            aria-label="Navegação principal"
        >
            <ul class="mx-auto grid h-[72px] max-w-lg grid-cols-4">
                <li v-for="tab in tabs" :key="tab.title">
                    <Link
                        :href="tab.href"
                        :data-test="`tab-${tab.title}`"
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
