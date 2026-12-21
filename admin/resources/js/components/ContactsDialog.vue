<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue';
import { toast } from 'vue-sonner';
import { PencilIcon, Trash2Icon, UserPlusIcon, SearchIcon, XIcon, UsersIcon } from '@lucide/vue';
import { fetchJson } from '../fetchJson';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import MailboxAvatar from '@/components/MailboxAvatar.vue';
import PagerBar from '@/components/PagerBar.vue';

// The address book of the open mailbox: any address, not only this server's.
const open = defineModel('open', { type: Boolean, default: false });

const contacts = ref([]);
const meta = ref({ current_page: 1, last_page: 1, per_page: 10, from: null, to: null, total: 0 });
const loading = ref(true);
const saving = ref(false);
const search = ref('');
const page = ref(1);
const perPage = ref(10);

// The form is hidden until "Add contact" or the pencil.
const formOpen = ref(false);
const editingId = ref(null);
const name = ref('');
const email = ref('');

async function load() {
    loading.value = true;
    try {
        const params = new URLSearchParams({ page: page.value, per_page: perPage.value, search: search.value.trim() });
        const data = await fetchJson(`/webmail/address-book?${params}`);
        contacts.value = data.contacts ?? [];
        meta.value = data.meta;

        // The last page emptied by a delete: step back.
        if (! contacts.value.length && page.value > 1) {
            page.value = Math.max(1, data.meta.last_page);
            await load();
        }
    } catch (e) {
        toast.error(e.message);
    } finally {
        loading.value = false;
    }
}

let searchTimer;
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => { page.value = 1; load(); }, 250);
});
onBeforeUnmount(() => clearTimeout(searchTimer));

function reset() {
    formOpen.value = false;
    editingId.value = null;
    name.value = '';
    email.value = '';
}

function startAdd() {
    reset();
    formOpen.value = true;
}

function edit(contact) {
    editingId.value = contact.id;
    name.value = contact.name ?? '';
    email.value = contact.email;
    formOpen.value = true;
}

async function save() {
    saving.value = true;
    try {
        const body = { name: name.value, email: email.value };
        if (editingId.value) {
            await fetchJson(`/webmail/address-book/${editingId.value}`, { method: 'PUT', body });
        } else {
            await fetchJson('/webmail/address-book', { method: 'POST', body });
        }
        reset();
        await load();
    } catch (e) {
        toast.error(e.message);
    } finally {
        saving.value = false;
    }
}

async function remove(contact) {
    try {
        await fetchJson(`/webmail/address-book/${contact.id}`, { method: 'DELETE' });
        if (editingId.value === contact.id) reset();
        await load();
    } catch (e) {
        toast.error(e.message);
    }
}

onMounted(load);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="gap-5 sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <UsersIcon class="size-5 text-muted-foreground" />
                    Contacts
                </DialogTitle>
                <DialogDescription>Saved addresses of this mailbox. They are suggested when you write a message.</DialogDescription>
            </DialogHeader>

            <div class="flex items-center gap-2">
                <div class="relative flex-1">
                    <SearchIcon class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="search" type="text" placeholder="Search by name or email..." class="pl-9 pr-9" />
                    <button
                        v-if="search"
                        type="button"
                        class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full p-1 text-muted-foreground hover:bg-accent hover:text-foreground"
                        aria-label="Clear search"
                        @click="search = ''"
                    >
                        <XIcon class="size-3.5" />
                    </button>
                </div>
                <Button class="gap-1.5 rounded-full" @click="startAdd">
                    <UserPlusIcon class="size-4" />
                    <span class="hidden sm:inline">Add contact</span>
                </Button>
            </div>

            <form v-if="formOpen" class="grid gap-3 rounded-xl border bg-muted/30 p-3 sm:grid-cols-[1fr_1.4fr_auto] sm:items-end" @submit.prevent="save">
                <div class="space-y-1.5">
                    <Label for="contact-name">Name</Label>
                    <Input id="contact-name" v-model="name" type="text" placeholder="Optional" autofocus />
                </div>
                <div class="space-y-1.5">
                    <Label for="contact-email">Email</Label>
                    <Input id="contact-email" v-model="email" type="email" placeholder="name@example.com" required />
                </div>
                <div class="flex gap-2">
                    <Button type="submit" :disabled="saving">{{ editingId ? 'Save' : 'Add' }}</Button>
                    <Button type="button" variant="ghost" @click="reset">Cancel</Button>
                </div>
            </form>

            <div>
                <div class="max-h-[45dvh] overflow-y-auto rounded-xl border sm:min-h-[22rem] sm:max-h-none sm:overflow-hidden" :class="loading && contacts.length ? 'opacity-60 transition-opacity' : ''">
                    <p v-if="loading && ! contacts.length" class="p-6 text-sm text-muted-foreground">Loading...</p>
                    <div v-else-if="! contacts.length" class="flex h-44 flex-col items-center justify-center gap-2 px-4 text-center sm:h-[22rem] text-sm text-muted-foreground">
                        <UsersIcon class="size-8 text-muted-foreground/40" />
                        {{ search.trim() ? 'No contacts match your search.' : 'No contacts yet.' }}
                    </div>
                    <ul v-else class="divide-y">
                        <li v-for="c in contacts" :key="c.id" class="group flex items-center gap-3 px-3 py-2.5 hover:bg-accent/40">
                            <MailboxAvatar :email="c.email" :name="c.name" size="sm" />
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">{{ c.name || c.email }}</p>
                                <p v-if="c.name" class="truncate text-sm text-muted-foreground">{{ c.email }}</p>
                            </div>
                            <Button variant="ghost" size="icon-sm" title="Edit" aria-label="Edit" @click="edit(c)">
                                <PencilIcon class="size-4" />
                            </Button>
                            <Button variant="ghost" size="icon-sm" title="Delete" aria-label="Delete" @click="remove(c)">
                                <Trash2Icon class="size-4" />
                            </Button>
                        </li>
                    </ul>
                </div>

                <PagerBar
                    :meta="meta"
                    @page="(p) => { page = p; load(); }"
                    @size="(n) => { perPage = n; page = 1; load(); }"
                />
            </div>
        </DialogContent>
    </Dialog>
</template>
