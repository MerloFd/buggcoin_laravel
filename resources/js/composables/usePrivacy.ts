import type { Ref } from 'vue';
import { ref } from 'vue';

const STORAGE_KEY = 'buggcoin:privacy';

function readStored(): boolean {
    try {
        return localStorage.getItem(STORAGE_KEY) === 'on';
    } catch {
        return false;
    }
}

// Shared across components: one toggle hides every amount in the app.
const hidden = ref(typeof window !== 'undefined' && readStored());

export function usePrivacy(): { hidden: Ref<boolean>; toggle: () => void } {
    function toggle(): void {
        hidden.value = !hidden.value;

        try {
            localStorage.setItem(STORAGE_KEY, hidden.value ? 'on' : 'off');
        } catch {
            // Private mode or blocked storage: the toggle still works for this visit.
        }
    }

    return { hidden, toggle };
}
