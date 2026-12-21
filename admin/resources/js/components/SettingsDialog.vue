<script setup>
import { ref, computed, onMounted } from 'vue';
import { toast } from 'vue-sonner';
import { SettingsIcon, PlusIcon, PencilIcon, Trash2Icon, XIcon, ArrowRightIcon } from '@lucide/vue';
import { fetchJson } from '../fetchJson';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import RichTextEditor from '@/components/RichTextEditor.vue';

// Settings of the open mailbox: the signature and the filters.
const open = defineModel('open', { type: Boolean, default: false });

const props = defineProps({
    // [{ name, label }] of the folders a filter can move mail to
    folders: { type: Array, default: () => [] },
});

const emit = defineEmits(['signature', 'swipe']);

const loading = ref(true);
const filtersAvailable = ref(true);

// ---- Signature ----
const signature = ref('');
const savingSignature = ref(false);

async function saveSignature() {
    savingSignature.value = true;
    try {
        const data = await fetchJson('/webmail/settings/signature', { method: 'PUT', body: { signature: signature.value } });
        signature.value = data.signature ?? '';
        emit('signature', data.signature);
        toast.success(data.signature ? 'Signature saved' : 'Signature removed');
    } catch (e) {
        toast.error(e.message);
    } finally {
        savingSignature.value = false;
    }
}

// ---- Swipe on a phone ----
const SWIPE_OPTIONS = {
    delete: 'Delete (to Trash)',
    archive: 'Archive',
    unread: 'Mark as read or unread',
    star: 'Star or remove the star',
    spam: 'Mark as spam',
    none: 'Nothing',
};
const swipe = ref({ right: 'delete', left: 'unread' });
const savingSwipe = ref(false);

async function saveSwipe() {
    savingSwipe.value = true;
    try {
        const data = await fetchJson('/webmail/settings/swipe', { method: 'PUT', body: swipe.value });
        emit('swipe', data.swipe);
        toast.success('Swipe actions saved');
    } catch (e) {
        toast.error(e.message);
    } finally {
        savingSwipe.value = false;
    }
}

// ---- Filters ----
const rules = ref([]);
const form = ref(null); // the filter being added or edited, null while the list is shown
const savingRule = ref(false);

const FIELDS = { from: 'From', to: 'To or Cc', subject: 'Subject' };
const OPS = { contains: 'contains', is: 'is exactly' };
const ACTIONS = { move: 'Move to folder', read: 'Mark as read', flag: 'Star' };

const folderOptions = computed(() => props.folders.filter((f) => ! f.virtual));
const folderLabel = (name) => folderOptions.value.find((f) => f.name === name)?.label ?? name;

const blankRule = () => ({
    id: null,
    name: '',
    enabled: true,
    match: 'all',
    conditions: [{ field: 'from', op: 'contains', value: '' }],
    actions: [{ type: 'move', folder: folderOptions.value.find((f) => f.name !== 'INBOX')?.name ?? 'INBOX' }],
});

function startAdd() {
    form.value = blankRule();
}

function startEdit(rule) {
    form.value = JSON.parse(JSON.stringify(rule));
}

function addCondition() {
    if (form.value.conditions.length < 5) form.value.conditions.push({ field: 'from', op: 'contains', value: '' });
}

function addAction() {
    if (form.value.actions.length < 5) form.value.actions.push({ type: 'read' });
}

function describe(rule) {
    const joiner = rule.match === 'any' ? ' or ' : ' and ';
    const when = rule.conditions.map((c) => `${FIELDS[c.field]} ${OPS[c.op]} "${c.value}"`).join(joiner);
    const then = rule.actions.map((a) => (a.type === 'move' ? `move to ${folderLabel(a.folder)}` : ACTIONS[a.type].toLowerCase())).join(', ');

    return { when, then };
}

const payload = (rule) => ({
    name: rule.name,
    enabled: rule.enabled,
    match: rule.match,
    conditions: rule.conditions,
    actions: rule.actions.map((a) => (a.type === 'move' ? a : { type: a.type })),
});

async function reloadRules() {
    rules.value = (await fetchJson('/webmail/settings')).rules ?? [];
}

async function saveRule() {
    savingRule.value = true;
    try {
        const rule = form.value;
        await fetchJson(rule.id ? `/webmail/rules/${rule.id}` : '/webmail/rules', {
            method: rule.id ? 'PUT' : 'POST',
            body: payload(rule),
        });
        form.value = null;
        await reloadRules();
        toast.success('Filter saved');
    } catch (e) {
        toast.error(e.message);
    } finally {
        savingRule.value = false;
    }
}

async function toggleRule(rule, enabled) {
    const before = rule.enabled;
    rule.enabled = enabled;
    try {
        await fetchJson(`/webmail/rules/${rule.id}`, { method: 'PUT', body: payload(rule) });
    } catch (e) {
        rule.enabled = before;
        toast.error(e.message);
    }
}

async function removeRule(rule) {
    try {
        await fetchJson(`/webmail/rules/${rule.id}`, { method: 'DELETE' });
        await reloadRules();
        toast.success('Filter deleted');
    } catch (e) {
        toast.error(e.message);
    }
}

onMounted(async () => {
    try {
        const data = await fetchJson('/webmail/settings');
        signature.value = data.signature ?? '';
        swipe.value = data.swipe ?? swipe.value;
        rules.value = data.rules ?? [];
        filtersAvailable.value = data.filtersAvailable;
    } catch (e) {
        toast.error(e.message);
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[calc(100dvh-2rem)] gap-5 overflow-y-auto sm:max-w-3xl">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2">
                    <SettingsIcon class="size-5 text-muted-foreground" />
                    Mailbox settings
                </DialogTitle>
                <DialogDescription>Apply to this mailbox only.</DialogDescription>
            </DialogHeader>

            <p v-if="loading" class="text-sm text-muted-foreground">Loading...</p>

            <Tabs v-else default-value="general">
                <TabsList>
                    <TabsTrigger value="general">General</TabsTrigger>
                    <TabsTrigger value="filters">Filters</TabsTrigger>
                </TabsList>

                <TabsContent value="general" class="mt-4 space-y-3">
                    <div>
                        <Label>Signature</Label>
                        <p class="text-sm text-muted-foreground">Added at the end of new messages, replies and forwards. You can change or delete it in the message.</p>
                    </div>
                    <RichTextEditor v-model="signature" compact />
                    <div class="flex justify-end">
                        <Button :disabled="savingSignature" @click="saveSignature">{{ savingSignature ? 'Saving...' : 'Save signature' }}</Button>
                    </div>

                    <div class="space-y-3 border-t pt-4">
                        <div>
                            <Label>Swipe on a phone</Label>
                            <p class="text-sm text-muted-foreground">What happens when you swipe a message in the list.</p>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label class="text-xs text-muted-foreground">Swipe right</Label>
                                <Select v-model="swipe.right">
                                    <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="(label, value) in SWIPE_OPTIONS" :key="value" :value="value">{{ label }}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div class="space-y-1.5">
                                <Label class="text-xs text-muted-foreground">Swipe left</Label>
                                <Select v-model="swipe.left">
                                    <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="(label, value) in SWIPE_OPTIONS" :key="value" :value="value">{{ label }}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <Button :disabled="savingSwipe" @click="saveSwipe">{{ savingSwipe ? 'Saving...' : 'Save swipe actions' }}</Button>
                        </div>
                    </div>
                </TabsContent>

                <TabsContent value="filters" class="mt-4 space-y-4">
                    <p v-if="! filtersAvailable" class="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm">
                        Filters need <code>DOVECOT_MASTER_PASSWORD</code> to be set in the admin panel.
                    </p>

                    <!-- The filter form -->
                    <form v-if="form" class="space-y-4 rounded-xl border bg-muted/30 p-4" @submit.prevent="saveRule">
                        <div class="space-y-1.5">
                            <Label for="rule-name">Name</Label>
                            <Input id="rule-name" v-model="form.name" type="text" placeholder="For example: Invoices" required maxlength="100" autofocus />
                        </div>

                        <div class="space-y-2">
                            <div class="flex items-center gap-2 text-sm">
                                <span>When</span>
                                <Select v-model="form.match">
                                    <SelectTrigger size="sm" class="w-32"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">all of</SelectItem>
                                        <SelectItem value="any">any of</SelectItem>
                                    </SelectContent>
                                </Select>
                                <span>these match</span>
                            </div>
                            <div v-for="(c, i) in form.conditions" :key="i" class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
                                <Select v-model="c.field">
                                    <SelectTrigger size="sm" class="w-28 shrink-0"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="(label, key) in FIELDS" :key="key" :value="key">{{ label }}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <Select v-model="c.op">
                                    <SelectTrigger size="sm" class="w-32 shrink-0"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="(label, key) in OPS" :key="key" :value="key">{{ label }}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <Input v-model="c.value" type="text" placeholder="Text" required maxlength="200" class="h-8 min-w-0 flex-1" />
                                <Button type="button" variant="ghost" size="icon-sm" title="Remove condition" :disabled="form.conditions.length === 1" @click="form.conditions.splice(i, 1)">
                                    <XIcon class="size-4" />
                                </Button>
                            </div>
                            <Button type="button" variant="ghost" size="sm" class="gap-1.5" :disabled="form.conditions.length >= 5" @click="addCondition">
                                <PlusIcon class="size-4" /> Add condition
                            </Button>
                        </div>

                        <div class="space-y-2">
                            <p class="text-sm">Then</p>
                            <div v-for="(a, i) in form.actions" :key="i" class="flex flex-wrap items-center gap-2 sm:flex-nowrap">
                                <Select :model-value="a.type" @update:model-value="(v) => { a.type = v; if (v === 'move') a.folder = folderOptions[0]?.name; else delete a.folder; }">
                                    <SelectTrigger size="sm" class="w-44 shrink-0"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="(label, key) in ACTIONS" :key="key" :value="key">{{ label }}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <Select v-if="a.type === 'move'" v-model="a.folder">
                                    <SelectTrigger size="sm" class="min-w-0 flex-1"><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="f in folderOptions" :key="f.name" :value="f.name">{{ f.label }}</SelectItem>
                                    </SelectContent>
                                </Select>
                                <span v-else class="flex-1" />
                                <Button type="button" variant="ghost" size="icon-sm" title="Remove action" :disabled="form.actions.length === 1" @click="form.actions.splice(i, 1)">
                                    <XIcon class="size-4" />
                                </Button>
                            </div>
                            <Button type="button" variant="ghost" size="sm" class="gap-1.5" :disabled="form.actions.length >= 5" @click="addAction">
                                <PlusIcon class="size-4" /> Add action
                            </Button>
                        </div>

                        <div class="flex justify-end gap-2">
                            <Button type="button" variant="ghost" @click="form = null">Cancel</Button>
                            <Button type="submit" :disabled="savingRule">{{ savingRule ? 'Saving...' : 'Save filter' }}</Button>
                        </div>
                    </form>

                    <!-- The list -->
                    <template v-else>
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm text-muted-foreground">Filters work on new incoming messages, from the top down.</p>
                            <Button class="gap-1.5 rounded-full" :disabled="! filtersAvailable" @click="startAdd">
                                <PlusIcon class="size-4" /> Add filter
                            </Button>
                        </div>

                        <div class="overflow-hidden rounded-xl border">
                            <p v-if="! rules.length" class="p-6 text-center text-sm text-muted-foreground">No filters yet.</p>
                            <ul v-else class="divide-y">
                                <li v-for="r in rules" :key="r.id" class="flex items-center gap-3 px-3 py-3">
                                    <Switch :model-value="r.enabled" :aria-label="`Turn ${r.name} on or off`" @update:model-value="(v) => toggleRule(r, v)" />
                                    <div class="min-w-0 flex-1" :class="r.enabled ? '' : 'opacity-60'">
                                        <p class="truncate text-sm font-medium">{{ r.name }}</p>
                                        <p class="flex flex-wrap items-center gap-x-1.5 text-xs text-muted-foreground">
                                            <span class="truncate">{{ describe(r).when }}</span>
                                            <ArrowRightIcon class="size-3 shrink-0" />
                                            <span class="truncate">{{ describe(r).then }}</span>
                                        </p>
                                    </div>
                                    <Button variant="ghost" size="icon-sm" title="Edit" aria-label="Edit" @click="startEdit(r)"><PencilIcon class="size-4" /></Button>
                                    <Button variant="ghost" size="icon-sm" title="Delete" aria-label="Delete" @click="removeRule(r)"><Trash2Icon class="size-4" /></Button>
                                </li>
                            </ul>
                        </div>
                    </template>
                </TabsContent>
            </Tabs>
        </DialogContent>
    </Dialog>
</template>
