<script setup>
import { Head, Link } from '@inertiajs/vue3';
import MailboxController from '@/actions/App/Http/Controllers/MailboxController';
import DomainController from '@/actions/App/Http/Controllers/DomainController';
import WebmailController from '@/actions/App/Http/Controllers/WebmailController';
import { ref, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { PlusIcon, Trash2Icon, PencilIcon, InboxIcon } from '@lucide/vue';
import AppLayout from '../../Layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import Pagination from '@/components/Pagination.vue';
import SortableHeader from '@/components/SortableHeader.vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import PasswordInput from '@/components/PasswordInput.vue';
import MailboxAvatar from '@/components/MailboxAvatar.vue';
import {
    Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow,
} from '@/components/ui/table';
import {
    Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter,
} from '@/components/ui/dialog';
import {
    AlertDialog, AlertDialogContent, AlertDialogHeader, AlertDialogTitle,
    AlertDialogDescription, AlertDialogFooter, AlertDialogCancel,
} from '@/components/ui/alert-dialog';

const props = defineProps({
    mailboxes: Object,
    domains: Array,
    createDomains: Array,
    webmailImpersonationEnabled: Boolean,
    filters: Object,
});

const query = ref({
    search: props.filters.search,
    status: props.filters.status,
    domain: props.filters.domain,
    sort: props.filters.sort,
    direction: props.filters.direction,
    per_page: props.filters.per_page,
});

function reload() {
    router.get(MailboxController.index(), query.value, { preserveState: true, preserveScroll: true, replace: true });
}

let searchTimeout;
watch(() => query.value.search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(reload, 300);
});

watch(() => query.value.status, reload);
// Changing the page size returns to the first page (no `page` is sent).
watch(() => query.value.per_page, reload);
watch(() => query.value.domain, reload);

function sort(field) {
    if (query.value.sort === field) {
        query.value.direction = query.value.direction === 'asc' ? 'desc' : 'asc';
    } else {
        query.value.sort = field;
        query.value.direction = 'asc';
    }
    reload();
}

// Switch a mailbox on or off from the list. A disabled mailbox can no longer sign in over IMAP/SMTP.
function toggleActive(mailbox) {
    router.put(MailboxController.update(mailbox.id), {
        name: mailbox.name,
        quota_mb: mailbox.quota_mb,
        is_active: ! mailbox.is_active,
    }, { preserveScroll: true });
}

function openWebmail(mailbox) {
    router.post(WebmailController.loginAsMailbox(mailbox.id));
}

const createOpen = ref(false);
// The address is built from a local part and a domain picked from the existing
// (active) domains, so an address on an unknown domain cannot even be typed.
const form = useForm({
    local: '',
    domain: props.createDomains[0] ?? '',
    password: '',
    name: '',
    quota_mb: 3072,
}).transform(({ local, domain, ...rest }) => ({
    ...rest,
    email: `${local.trim().toLowerCase()}@${domain}`,
}));

// Keep the address valid while typing: lowercase letters, digits and . _ + -
function cleanLocal() {
    form.local = form.local.toLowerCase().replace(/[^a-z0-9._+-]/g, '');
}

function openCreate() {
    form.clearErrors();
    // Preselect the domain currently used as a filter.
    if (props.filters.domain && props.filters.domain !== 'all' && props.createDomains.includes(props.filters.domain)) {
        form.domain = props.filters.domain;
    } else if (! props.createDomains.includes(form.domain)) {
        form.domain = props.createDomains[0] ?? '';
    }
    createOpen.value = true;
}

function submit() {
    form.submit(MailboxController.store(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('local', 'password', 'name');
            createOpen.value = false;
        },
    });
}

const editing = ref(null);
const editForm = useForm({
    password: '',
    name: '',
    quota_mb: 3072,
    is_active: true,
});

function startEdit(mailbox) {
    editForm.clearErrors();
    editForm.password = '';
    editForm.name = mailbox.name ?? '';
    editForm.quota_mb = mailbox.quota_mb;
    editForm.is_active = mailbox.is_active;
    editing.value = mailbox;
}

function submitEdit() {
    editForm.submit(MailboxController.update(editing.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = null;
        },
    });
}

const deleteTarget = ref(null);

function confirmDelete() {
    router.delete(MailboxController.destroy(deleteTarget.value.id), {
        preserveScroll: true,
        onFinish: () => {
            deleteTarget.value = null;
        },
    });
}
</script>

<template>
    <AppLayout>
        <Head title="Mailboxes" />
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-xl font-semibold">Mailboxes</h2>
            <Dialog v-model:open="createOpen">
                <Button v-if="createDomains.length || $page.props.auth.user.is_admin" @click="openCreate">
                    <PlusIcon class="size-4" />
                    Add mailbox
                </Button>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Add mailbox</DialogTitle>
                    </DialogHeader>
                    <p v-if="! createDomains.length" class="rounded-md bg-muted px-3 py-3 text-sm text-muted-foreground">
                        There are no active domains yet. A mailbox can only be created on an existing domain,
                        <Link :href="DomainController.index.url()" class="text-foreground underline underline-offset-4" @click="createOpen = false">add a domain</Link>
                        first.
                    </p>
                    <form v-else @submit.prevent="submit" class="space-y-4">
                        <div class="space-y-1.5">
                            <Label for="email-local">Email</Label>
                            <div class="flex items-center gap-2">
                                <Input
                                    id="email-local"
                                    v-model="form.local"
                                    type="text"
                                    inputmode="email"
                                    autocapitalize="off"
                                    autocomplete="off"
                                    spellcheck="false"
                                    placeholder="name"
                                    class="min-w-0 flex-1"
                                    autofocus
                                    @input="cleanLocal"
                                />
                                <span class="text-muted-foreground">@</span>
                                <Select v-model="form.domain">
                                    <SelectTrigger class="w-full max-w-48 sm:w-48" aria-label="Domain">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="domain in createDomains" :key="domain" :value="domain">{{ domain }}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <p v-if="form.errors.email" class="text-sm text-destructive">{{ form.errors.email }}</p>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="password">Password</Label>
                            <PasswordInput id="password" v-model="form.password" />
                            <p class="text-xs text-muted-foreground">At least 8 characters. Hidden by default, use the eye to show it.</p>
                            <p v-if="form.errors.password" class="text-sm text-destructive">{{ form.errors.password }}</p>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="name">Owner name</Label>
                            <Input id="name" v-model="form.name" type="text" />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="quota">Quota, MB</Label>
                            <Input id="quota" v-model.number="form.quota_mb" type="number" min="1" />
                        </div>
                        <DialogFooter>
                            <Button type="submit" :disabled="form.processing || ! form.local">Create</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </div>

        <div class="mb-4 grid grid-cols-2 gap-3 sm:flex sm:items-center">
            <Input v-model="query.search" placeholder="Search mailboxes..." class="col-span-2 sm:w-64" />
            <Select v-model="query.status">
                <SelectTrigger class="w-full sm:w-40" aria-label="Status">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">All statuses</SelectItem>
                    <SelectItem value="active">Active</SelectItem>
                    <SelectItem value="disabled">Disabled</SelectItem>
                </SelectContent>
            </Select>
            <Select v-model="query.domain">
                <SelectTrigger class="w-full sm:w-48" aria-label="Domain">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">All domains</SelectItem>
                    <SelectItem v-for="domain in domains" :key="domain" :value="domain">{{ domain }}</SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div class="rounded-xl border bg-card">
            <!-- Phones: one card per mailbox -->
            <ul class="divide-y sm:hidden">
                <li v-for="mailbox in mailboxes.data" :key="mailbox.id" class="space-y-3 p-4">
                    <div class="flex items-center gap-3">
                        <MailboxAvatar :email="mailbox.email" :name="mailbox.name" />
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium">{{ mailbox.email }}</p>
                            <p class="truncate text-xs text-muted-foreground">{{ mailbox.name ? `${mailbox.name} · ` : '' }}{{ mailbox.quota_mb }} MB</p>
                        </div>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <label class="flex items-center gap-2 text-sm text-muted-foreground">
                            <Switch v-if="mailbox.can_manage" :model-value="mailbox.is_active" @update:model-value="toggleActive(mailbox)" />
                            {{ mailbox.is_active ? 'Active' : 'Disabled' }}
                        </label>
                        <div class="flex items-center gap-1">
                            <Button variant="ghost" size="icon-sm" aria-label="Edit" @click="startEdit(mailbox)">
                                <PencilIcon class="size-4" />
                            </Button>
                            <Button v-if="mailbox.can_manage" variant="ghost" size="icon-sm" aria-label="Delete" @click="deleteTarget = mailbox">
                                <Trash2Icon class="size-4 text-destructive" />
                            </Button>
                            <Button v-if="webmailImpersonationEnabled" variant="outline" size="sm" class="ml-3 gap-1.5" @click="openWebmail(mailbox)">
                                <InboxIcon class="size-4" />
                                Open
                            </Button>
                        </div>
                    </div>
                </li>
                <li v-if="mailboxes.data.length === 0" class="p-6 text-center text-sm text-muted-foreground">No mailboxes found.</li>
            </ul>

            <Table class="hidden sm:table">
                <TableHeader>
                    <TableRow>
                        <SortableHeader field="email" :sort="query.sort" :direction="query.direction" @sort="sort">Email</SortableHeader>
                        <TableHead class="hidden md:table-cell">Owner</TableHead>
                        <SortableHeader class="hidden md:table-cell" field="quota_mb" :sort="query.sort" :direction="query.direction" @sort="sort">Quota, MB</SortableHeader>
                        <TableHead class="hidden sm:table-cell">Status</TableHead>
                        <TableHead></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="mailbox in mailboxes.data" :key="mailbox.id">
                        <TableCell class="whitespace-normal break-all font-medium">
                            <div class="flex items-center gap-3">
                                <MailboxAvatar :email="mailbox.email" :name="mailbox.name" />
                                <div class="min-w-0">
                                    {{ mailbox.email }}
                                    <!-- Phones: the hidden columns move under the address -->
                                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-normal text-muted-foreground md:hidden">
                                        <span v-if="mailbox.name">{{ mailbox.name }}</span>
                                        <span>{{ mailbox.quota_mb }} MB</span>
                                        <span v-if="mailbox.can_manage" class="flex items-center gap-1.5 sm:hidden">
                                            <Switch :model-value="mailbox.is_active" @update:model-value="toggleActive(mailbox)" />
                                            {{ mailbox.is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </TableCell>
                        <TableCell class="hidden text-muted-foreground md:table-cell">{{ mailbox.name || '—' }}</TableCell>
                        <TableCell class="hidden text-muted-foreground md:table-cell">{{ mailbox.quota_mb }}</TableCell>
                        <TableCell class="hidden sm:table-cell">
                            <Switch v-if="mailbox.can_manage" :model-value="mailbox.is_active" @update:model-value="toggleActive(mailbox)" />
                            <span v-else class="text-sm text-muted-foreground">{{ mailbox.is_active ? 'Active' : 'Disabled' }}</span>
                        </TableCell>
                        <TableCell class="space-x-0.5 px-2 text-right sm:space-x-1 sm:px-4">
                            <Button
                                v-if="webmailImpersonationEnabled"
                                variant="outline"
                                size="sm"
                                class="mr-1 gap-1.5"
                                title="Open this mailbox in webmail"
                                @click="openWebmail(mailbox)"
                            >
                                <InboxIcon class="size-4" />
                                <span class="hidden sm:inline">Open</span>
                            </Button>
                            <Button variant="ghost" size="icon-sm" @click="startEdit(mailbox)">
                                <PencilIcon class="size-4" />
                            </Button>
                            <Button v-if="mailbox.can_manage" variant="ghost" size="icon-sm" @click="deleteTarget = mailbox">
                                <Trash2Icon class="size-4 text-destructive" />
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="mailboxes.data.length === 0" :colspan="5">No mailboxes found.</TableEmpty>
                </TableBody>
            </Table>
            <Pagination :meta="mailboxes" :sizes="[10, 20, 50, 100]" :per-page="query.per_page" @size="(n) => (query.per_page = n)" />
        </div>

        <AlertDialog :open="deleteTarget !== null" @update:open="(v) => !v && (deleteTarget = null)">
            <AlertDialogContent v-if="deleteTarget">
                <AlertDialogHeader>
                    <AlertDialogTitle>Delete mailbox {{ deleteTarget.email }}?</AlertDialogTitle>
                    <AlertDialogDescription>This cannot be undone.</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <Button variant="destructive" @click="confirmDelete">Delete</Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <Dialog :open="editing !== null" @update:open="(v) => !v && (editing = null)">
            <DialogContent v-if="editing">
                <DialogHeader>
                    <DialogTitle>{{ editing.email }}</DialogTitle>
                </DialogHeader>
                <form @submit.prevent="submitEdit" class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="edit-password">New password</Label>
                        <PasswordInput id="edit-password" v-model="editForm.password" placeholder="Leave empty to keep current" />
                        <p v-if="editForm.errors.password" class="text-sm text-destructive">{{ editForm.errors.password }}</p>
                    </div>
                    <div class="space-y-1.5">
                        <Label for="edit-name">Owner name</Label>
                        <Input id="edit-name" v-model="editForm.name" type="text" />
                    </div>
                    <template v-if="editing.can_manage">
                        <div class="space-y-1.5">
                            <Label for="edit-quota">Quota, MB</Label>
                            <Input id="edit-quota" v-model.number="editForm.quota_mb" type="number" min="1" />
                        </div>
                        <div class="flex items-center gap-2">
                            <Switch v-model="editForm.is_active" />
                            <Label>Active</Label>
                        </div>
                    </template>
                    <DialogFooter>
                        <Button type="submit" :disabled="editForm.processing">Save</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AppLayout>
</template>
