<script setup>
import MailboxAvatar from '@/components/MailboxAvatar.vue';

// Dropdown under a recipient field. Put it inside a `relative` wrapper. Mouse down is
// cancelled so the input keeps focus and the pick is not lost to a blur.
defineProps({
    items: { type: Array, required: true },
    active: { type: Number, default: 0 },
});

const emit = defineEmits(['pick', 'hover']);
</script>

<template>
    <ul
        v-if="items.length"
        role="listbox"
        class="absolute left-0 top-full z-50 mt-1 max-h-64 w-full max-w-md overflow-y-auto rounded-xl border bg-popover p-1 text-popover-foreground shadow-lg"
    >
        <li
            v-for="(c, i) in items"
            :key="c.email"
            role="option"
            :aria-selected="i === active"
            class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-1.5"
            :class="i === active ? 'bg-accent' : ''"
            @mousedown.prevent="emit('pick', c)"
            @mousemove="emit('hover', i)"
        >
            <MailboxAvatar :email="c.email" :name="c.name" size="xs" />
            <span class="min-w-0 flex-1">
                <span v-if="c.name" class="block truncate text-sm font-medium leading-tight">{{ c.name }}</span>
                <span class="block truncate text-sm leading-tight" :class="c.name ? 'text-muted-foreground' : ''">{{ c.email }}</span>
            </span>
        </li>
    </ul>
</template>
