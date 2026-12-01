import type { Ref } from 'vue';
import { ref } from 'vue';

const SIDEBAR_KEY = 'buggcoin:sidebar';

function readCollapsed(): boolean {
    try {
        return localStorage.getItem(SIDEBAR_KEY) === 'collapsed';
    } catch {
        return false;
    }
}

// App-wide shell state: one sidebar and one command palette for every page.
const collapsed = ref(typeof window !== 'undefined' && readCollapsed());
const paletteOpen = ref(false);
const entryOpen = ref(false);

export function useShell(): {
    collapsed: Ref<boolean>;
    toggleSidebar: () => void;
    paletteOpen: Ref<boolean>;
    openPalette: () => void;
    entryOpen: Ref<boolean>;
    openEntry: () => void;
} {
    function toggleSidebar(): void {
        collapsed.value = !collapsed.value;

        try {
            localStorage.setItem(
                SIDEBAR_KEY,
                collapsed.value ? 'collapsed' : 'expanded',
            );
        } catch {
            // Storage blocked: the choice lasts for this visit only.
        }
    }

    return {
        collapsed,
        toggleSidebar,
        paletteOpen,
        openPalette: () => (paletteOpen.value = true),
        entryOpen,
        openEntry: () => (entryOpen.value = true),
    };
}

/** What a page shows in the header: its title and, when it has one, the month switch. */
export type PageHeader = {
    title?: string;
    month?: {
        label: string;
        previousHref: string;
        nextHref: string | null;
    } | null;
};
