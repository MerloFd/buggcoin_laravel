<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    CreditCard,
    Eye,
    EyeOff,
    Home,
    Landmark,
    List,
    LogOut,
    Moon,
    Palette,
    PanelLeftClose,
    PanelLeftOpen,
    Plus,
    Search,
    Settings,
    Sun,
    Wallet,
} from '@lucide/vue';
import { onKeyStroke } from '@vueuse/core';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import BrandLogo from '@/components/BrandLogo.vue';
import CommandPalette from '@/components/CommandPalette.vue';
import NewEntryDialog from '@/components/NewEntryDialog.vue';
import Money from '@/components/Money.vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Toaster } from '@/components/ui/sonner';
import { useAppearance } from '@/composables/useAppearance';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { usePrivacy } from '@/composables/usePrivacy';
import type { PageHeader } from '@/composables/useShell';
import { useShell } from '@/composables/useShell';
import { dashboard, logout } from '@/routes';
import { edit as appearance } from '@/routes/appearance';
import { index as banks } from '@/routes/banks';
import { index as commitments } from '@/routes/commitments';
import { edit as settings } from '@/routes/profile';
import { index as transactions } from '@/routes/transactions';

const props = defineProps<PageHeader>();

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
const demo = computed(() => page.props.demo === true);
const initials = computed(() =>
    (user.value?.name ?? '?')
        .trim()
        .split(/\s+/)
        .map((word) => word[0])
        .slice(0, 2)
        .join('')
        .toUpperCase(),
);

const { isCurrentOrParentUrl } = useCurrentUrl();
const { hidden, toggle: togglePrivacy } = usePrivacy();
const { collapsed, toggleSidebar, openPalette, openEntry } = useShell();
const { resolvedAppearance, updateAppearance } = useAppearance();

const dark = computed(() => resolvedAppearance.value === 'dark');
const toggleTheme = () => updateAppearance(dark.value ? 'light' : 'dark');

// Ctrl+K / Cmd+K opens the command palette from anywhere.
onKeyStroke('k', (event) => {
    if (event.ctrlKey || event.metaKey) {
        event.preventDefault();
        openPalette();
    }
});

const iconButton =
    'flex size-10 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-colors hover:bg-accent hover:text-foreground focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none';
</script>

<template>
    <div class="min-h-dvh bg-background text-foreground">
        <!-- Desktop sidebar: navigation and every account's balance; collapses to icons. -->
        <aside
            class="fixed inset-y-0 left-0 z-30 hidden flex-col border-r border-border bg-card transition-[width] duration-200 motion-reduce:transition-none lg:flex"
            :class="collapsed ? 'w-[76px]' : 'w-72'"
            aria-label="Menu lateral"
        >
            <div class="flex h-16 items-center px-4">
                <Link
                    :href="dashboard()"
                    class="flex min-h-11 items-center"
                    aria-label="BuggCoin, início"
                >
                    <AppLogoIcon v-if="collapsed" class="h-8" />
                    <BrandLogo v-else size="sm" />
                </Link>
            </div>

            <nav class="px-3 pt-2" aria-label="Navegação lateral">
                <ul class="flex flex-col gap-0.5">
                    <li v-for="tab in tabs" :key="tab.title">
                        <Link
                            :href="tab.href"
                            class="flex h-10 items-center gap-3 rounded-md px-3 text-sm font-medium transition-colors"
                            :class="[
                                isCurrentOrParentUrl(tab.href)
                                    ? 'bg-secondary text-foreground'
                                    : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                                { 'justify-center px-0': collapsed },
                            ]"
                            :aria-current="
                                isCurrentOrParentUrl(tab.href)
                                    ? 'page'
                                    : undefined
                            "
                            :aria-label="collapsed ? tab.title : undefined"
                            :title="collapsed ? tab.title : undefined"
                        >
                            <component
                                :is="tab.icon"
                                class="size-[18px] shrink-0"
                                :class="{
                                    'text-primary': isCurrentOrParentUrl(
                                        tab.href,
                                    ),
                                }"
                            />
                            <span v-if="!collapsed">{{ tab.title }}</span>
                        </Link>
                    </li>
                </ul>
            </nav>

            <section
                v-if="accounts.length && !collapsed"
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
                            :direction="
                                account.type === 'credit_card'
                                    ? 'out'
                                    : undefined
                            "
                            class="text-[13px]"
                        />
                    </li>
                </ul>
                <p class="px-3 pt-1 text-[11px] text-muted-foreground">
                    No cartão, o valor com − é a fatura em aberto: o que você
                    deve.
                </p>
            </section>
            <div v-else class="flex-1" />

            <div class="border-t border-border p-3">
                <button
                    type="button"
                    class="flex h-10 w-full items-center gap-3 rounded-md px-3 text-sm text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                    :class="{ 'justify-center px-0': collapsed }"
                    :aria-label="collapsed ? 'Expandir menu' : 'Recolher menu'"
                    :aria-expanded="!collapsed"
                    @click="toggleSidebar"
                >
                    <PanelLeftOpen v-if="collapsed" class="size-[18px]" />
                    <PanelLeftClose v-else class="size-[18px]" />
                    <span v-if="!collapsed">Recolher menu</span>
                </button>
            </div>
        </aside>

        <div
            class="transition-[padding] duration-200 motion-reduce:transition-none"
            :class="collapsed ? 'lg:pl-[76px]' : 'lg:pl-72'"
        >
            <!-- Main header: page title and month, search, theme, privacy and the owner. -->
            <header
                class="sticky top-0 z-20 border-b border-border bg-background/95 backdrop-blur"
            >
                <p
                    v-if="demo"
                    class="border-b border-amber/30 bg-amber/10 px-4 py-1.5 text-center text-xs text-amber lg:px-10"
                    role="note"
                >
                    Dados de demonstração: bancos e transações fictícios.
                </p>
                <!-- Mobile brand row. -->
                <div
                    class="flex h-14 items-center justify-between px-4 lg:hidden"
                >
                    <Link
                        :href="dashboard()"
                        class="flex min-h-11 items-center"
                        aria-label="BuggCoin, início"
                    >
                        <BrandLogo size="sm" />
                    </Link>
                    <div class="flex items-center">
                        <button
                            type="button"
                            :class="iconButton"
                            aria-label="Buscar"
                            @click="openPalette"
                        >
                            <Search class="size-5" />
                        </button>
                        <button
                            type="button"
                            :class="iconButton"
                            data-test="privacy-mobile"
                            :aria-pressed="hidden"
                            :aria-label="
                                hidden ? 'Mostrar valores' : 'Ocultar valores'
                            "
                            @click="togglePrivacy"
                        >
                            <EyeOff v-if="hidden" class="size-5" />
                            <Eye v-else class="size-5" />
                        </button>
                    </div>
                </div>

                <div class="flex h-14 items-center gap-3 px-4 lg:h-16 lg:px-10">
                    <!-- On phones the bottom bar already shows the page; the month switch needs the room. -->
                    <h1
                        class="min-w-0 truncate font-display text-[22px] leading-7 font-semibold"
                        :class="{ 'max-lg:sr-only': props.month }"
                    >
                        {{ props.title ?? 'BuggCoin' }}
                    </h1>

                    <!-- Desktop: search in the middle of the header. -->
                    <div
                        class="hidden min-w-0 flex-1 justify-center px-4 lg:flex"
                    >
                        <button
                            type="button"
                            class="flex h-10 w-full max-w-md min-w-40 items-center gap-2 rounded-md border border-border bg-card px-3 text-sm whitespace-nowrap text-muted-foreground transition-colors hover:border-primary/60 hover:text-foreground"
                            aria-label="Buscar telas, ações ou transações (Ctrl+K)"
                            @click="openPalette"
                        >
                            <Search class="size-4 shrink-0" />
                            <span class="truncate">Buscar…</span>
                            <kbd
                                class="ml-auto shrink-0 rounded-xs border border-border px-1.5 font-mono text-[11px]"
                                >Ctrl K</kbd
                            >
                        </button>
                    </div>

                    <!-- Month switch on the right, with a clear border and full-contrast text. -->
                    <div
                        v-if="props.month"
                        class="ml-auto flex h-10 items-center rounded-md border border-primary/50 bg-card lg:ml-0"
                    >
                        <Link
                            :href="props.month.previousHref"
                            preserve-scroll
                            class="flex h-full w-10 items-center justify-center rounded-l-md text-foreground transition-colors hover:bg-accent"
                            aria-label="Mês anterior"
                        >
                            <ChevronLeft class="size-4" />
                        </Link>
                        <span
                            class="min-w-[8.5rem] border-x border-border text-center text-sm font-semibold"
                            aria-live="polite"
                            >{{ props.month.label }}</span
                        >
                        <Link
                            v-if="props.month.nextHref"
                            :href="props.month.nextHref"
                            preserve-scroll
                            class="flex h-full w-10 items-center justify-center rounded-r-md text-foreground transition-colors hover:bg-accent"
                            aria-label="Próximo mês"
                        >
                            <ChevronRight class="size-4" />
                        </Link>
                        <span
                            v-else
                            class="flex h-full w-10 items-center justify-center text-muted-foreground opacity-40"
                            aria-hidden="true"
                        >
                            <ChevronRight class="size-4" />
                        </span>
                    </div>

                    <div
                        class="hidden items-center gap-1 lg:flex"
                        :class="{ 'ml-auto': !props.month }"
                    >
                        <button
                            type="button"
                            class="mr-1 flex h-10 items-center gap-1.5 rounded-md bg-primary px-3 text-sm font-medium whitespace-nowrap text-primary-foreground transition-colors hover:bg-primary/90"
                            aria-label="Novo lançamento"
                            @click="openEntry"
                        >
                            <Plus class="size-4" />
                            <span class="hidden xl:inline"
                                >Novo lançamento</span
                            >
                        </button>
                        <button
                            type="button"
                            :class="iconButton"
                            :aria-label="
                                dark ? 'Usar tema claro' : 'Usar tema escuro'
                            "
                            @click="toggleTheme"
                        >
                            <Sun v-if="dark" class="size-[18px]" />
                            <Moon v-else class="size-[18px]" />
                        </button>
                        <button
                            type="button"
                            :class="iconButton"
                            :aria-pressed="hidden"
                            :aria-label="
                                hidden ? 'Mostrar valores' : 'Ocultar valores'
                            "
                            @click="togglePrivacy"
                        >
                            <EyeOff v-if="hidden" class="size-[18px]" />
                            <Eye v-else class="size-[18px]" />
                        </button>
                    </div>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                class="ml-auto flex h-10 items-center gap-2 rounded-md px-1.5 transition-colors hover:bg-accent lg:ml-1 xl:pr-3"
                                aria-label="Menu da conta"
                            >
                                <span
                                    class="flex size-8 items-center justify-center rounded-md bg-secondary font-display text-[13px] font-semibold text-primary"
                                    aria-hidden="true"
                                    >{{ initials }}</span
                                >
                                <span
                                    class="hidden max-w-40 truncate text-sm font-medium xl:inline"
                                    >{{ user?.name }}</span
                                >
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-56">
                            <DropdownMenuLabel class="flex flex-col">
                                <span class="truncate">{{ user?.name }}</span>
                                <span
                                    class="truncate text-xs font-normal text-muted-foreground"
                                    >{{ user?.email }}</span
                                >
                            </DropdownMenuLabel>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem as-child>
                                <Link :href="settings()" class="w-full">
                                    <Settings /> Configurações
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem as-child>
                                <Link :href="appearance()" class="w-full">
                                    <Palette /> Aparência
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                class="lg:hidden"
                                @select="toggleTheme"
                            >
                                <Sun v-if="dark" />
                                <Moon v-else />
                                {{ dark ? 'Tema claro' : 'Tema escuro' }}
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem as-child>
                                <Link
                                    :href="logout()"
                                    as="button"
                                    class="w-full"
                                    data-test="logout-button"
                                >
                                    <LogOut /> Sair
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </header>

            <main
                class="mx-auto w-full max-w-lg px-4 pt-4 pb-28 lg:max-w-6xl lg:px-10 lg:pt-8 lg:pb-12"
            >
                <slot />
            </main>
        </div>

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

        <!-- Mobile: new entry button above the bottom bar. -->
        <button
            type="button"
            class="fixed right-4 bottom-[calc(88px+env(safe-area-inset-bottom))] z-20 flex size-14 items-center justify-center rounded-md bg-primary text-primary-foreground transition-transform active:scale-95 motion-reduce:transition-none lg:hidden"
            aria-label="Novo lançamento"
            @click="openEntry"
        >
            <Plus class="size-6" />
        </button>

        <CommandPalette />
        <NewEntryDialog />
        <Toaster />
    </div>
</template>
