import { ref, computed, watch } from 'vue';

// Contacts whose name or address contains the query, those that start with it first.
export function matchContacts(contacts, query, exclude = [], limit = 8) {
    const q = String(query ?? '').trim().toLowerCase();
    const skip = new Set(exclude.map((a) => a.toLowerCase()));
    const ranked = [];

    for (const c of contacts) {
        if (skip.has(c.email.toLowerCase())) continue;

        const email = c.email.toLowerCase();
        const name = (c.name ?? '').toLowerCase();
        let rank = 0;

        if (q) {
            if (email.startsWith(q) || name.startsWith(q)) rank = 1;
            else if (email.includes(q) || name.includes(q)) rank = 2;
            else continue;
        }

        ranked.push({ c, rank });
    }

    return ranked.sort((a, b) => a.rank - b.rank).slice(0, limit).map((r) => r.c);
}

// State and keys of a suggestion list under a text input: show while focused, arrows move, Enter/Tab pick, Esc closes.
export function useContactSuggest({ contacts, query, exclude, onPick }) {
    const focused = ref(false);
    const dismissed = ref(false);
    const active = ref(0);
    const navigated = ref(false);
    let justPicked = false;

    const items = computed(() => {
        if (! focused.value || dismissed.value) return [];

        // An empty field shows only a few; the rest is found by typing.
        const found = matchContacts(contacts.value, query.value, exclude?.value ?? [], String(query.value).trim() ? 8 : 3);

        // Nothing left to suggest when the field already holds exactly that address.
        return found.length === 1 && found[0].email.toLowerCase() === String(query.value).trim().toLowerCase() ? [] : found;
    });

    watch(query, () => {
        // The change made by a pick itself keeps the list closed until the next keystroke.
        if (justPicked) {
            justPicked = false;

            return;
        }

        active.value = 0;
        navigated.value = false;
        dismissed.value = false;
    });

    function pick(contact) {
        const before = String(query.value);
        onPick(contact);
        justPicked = String(query.value) !== before;
        dismissed.value = true;
        active.value = 0;
        navigated.value = false;
    }

    /** True when the key was used by the list, so the input must not handle it. */
    function onKeydown(event) {
        if (! items.value.length) return false;

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            active.value = (active.value + step + items.value.length) % items.value.length;
            navigated.value = true;

            return true;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            event.stopPropagation();
            dismissed.value = true;

            return true;
        }

        // A typed full address is not replaced by a suggestion unless it was chosen with the arrows.
        const typedAddress = String(query.value).includes('@');

        if ((event.key === 'Enter' || event.key === 'Tab') && (navigated.value || ! typedAddress)) {
            if (event.key === 'Tab' && ! String(query.value).trim() && ! navigated.value) return false;

            event.preventDefault();
            pick(items.value[active.value]);

            return true;
        }

        return false;
    }

    return {
        items, active, focused, onKeydown, pick,
        onFocus: () => { focused.value = true; dismissed.value = false; },
        onBlur: () => { focused.value = false; },
    };
}
