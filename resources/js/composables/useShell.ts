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
// The manual entry being edited; null when the dialog creates a new one.
const editingEntry = ref<EditableEntry | null>(null);

/** A manual entry as the entry dialog edits it. */
export type EditableEntry = {
    id: number;
    direction: 'in' | 'out';
    amountCents: number;
    description: string;
    category: string | null;
    occurredOn: string;
};

export function useShell(): {
    collapsed: Ref<boolean>;
    toggleSidebar: () => void;
    paletteOpen: Ref<boolean>;
    openPalette: () => void;
    entryOpen: Ref<boolean>;
    openEntry: () => void;
    editingEntry: Ref<EditableEntry | null>;
    editEntry: (entry: EditableEntry) => void;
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
        openEntry: () => {
            editingEntry.value = null;
            entryOpen.value = true;
        },
        editingEntry,
        editEntry: (entry: EditableEntry) => {
            editingEntry.value = entry;
            entryOpen.value = true;
        },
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
