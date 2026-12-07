<script setup>
import { ref, computed } from 'vue';
import { XIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import ContactSuggestions from '@/components/ContactSuggestions.vue';
import { useContactSuggest } from '@/lib/contacts';

// Chip input for email addresses: Enter, comma, space, blur or paste commits them.
// While typing it suggests contacts (by name or address).
const model = defineModel({ type: Array, default: () => [] });

const props = defineProps({
    // [{ email, name }] offered while typing
    contacts: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'name@example.com' },
    id: { type: String, default: undefined },
});

const draft = ref('');
const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const suggest = useContactSuggest({
    contacts: computed(() => props.contacts),
    query: draft,
    exclude: model,
    onPick(contact) {
        if (! model.value.includes(contact.email)) {
            model.value = [...model.value, contact.email];
        }
        draft.value = '';
    },
});

function commit() {
    const parts = draft.value.split(/[,;\s]+/).map((p) => p.trim()).filter(Boolean);
    const next = [...model.value];
    const rejected = [];

    for (const part of parts) {
        if (! EMAIL.test(part)) {
            rejected.push(part);
        } else if (! next.includes(part)) {
            next.push(part);
        }
    }

    model.value = next;
    // Keep what was typed if it isn't a valid address, so it can be fixed.
    draft.value = rejected.join(' ');
    if (rejected.length) {
        toast.error(`Not a valid email: ${rejected.join(', ')}`);
    }
}

// A saved name is shown on the chip, the address stays in the tooltip.
function label(address) {
    const found = props.contacts.find((c) => c.email.toLowerCase() === address.toLowerCase());
    return found?.name || address;
}

function remove(address) {
    model.value = model.value.filter((a) => a !== address);
}

function onKeydown(event) {
    if (suggest.onKeydown(event)) return;

    if (event.key === 'Enter' || event.key === ',') {
        event.preventDefault();
        commit();
    } else if (event.key === ' ' && draft.value.includes('@')) {
        // A space ends an address, but not a name being searched for ("Ann Lee").
        commit();
    } else if (event.key === 'Backspace' && ! draft.value && model.value.length) {
        model.value = model.value.slice(0, -1);
    }
}

function onBlur() {
    suggest.onBlur();
    // A name that was only searched for is not an address: drop it quietly instead of an error.
    if (draft.value.includes('@')) commit();
    else draft.value = '';
}

defineExpose({ commit });
</script>

<template>
    <div class="relative flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
        <span
            v-for="address in model"
            :key="address"
            class="inline-flex max-w-full items-center gap-1 rounded-full bg-secondary py-0.5 pl-2.5 pr-1 text-xs"
            :title="address"
        >
            <span class="truncate">{{ label(address) }}</span>
            <button type="button" class="rounded-full p-0.5 text-muted-foreground hover:bg-background hover:text-foreground" :aria-label="`Remove ${address}`" @click="remove(address)">
                <XIcon class="size-3" />
            </button>
        </span>
        <input
            :id="id"
            v-model="draft"
            type="text"
            inputmode="email"
            autocapitalize="off"
            autocomplete="off"
            :placeholder="model.length ? '' : placeholder"
            class="min-w-32 flex-1 bg-transparent py-1 text-sm outline-none placeholder:text-muted-foreground"
            @focus="suggest.onFocus"
            @keydown="onKeydown"
            @blur="onBlur"
            @paste="() => $nextTick(commit)"
        />
        <ContactSuggestions :items="suggest.items.value" :active="suggest.active.value" @pick="suggest.pick" @hover="(i) => (suggest.active.value = i)" />
    </div>
</template>
