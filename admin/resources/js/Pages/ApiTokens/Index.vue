<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import ApiTokenController from '@/actions/App/Http/Controllers/ApiTokenController';
import { toast } from 'vue-sonner';
import { PlusIcon, Trash2Icon, CopyIcon } from '@lucide/vue';
import { buildZones, errors } from './docs';
import AppLayout from '../../Layouts/AppLayout.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow,
} from '@/components/ui/table';
import {
    Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogFooter,
} from '@/components/ui/dialog';
import {
    AlertDialog, AlertDialogContent, AlertDialogHeader, AlertDialogTitle,
    AlertDialogDescription, AlertDialogFooter, AlertDialogCancel,
} from '@/components/ui/alert-dialog';

const props = defineProps({
    tokens: Array,
    scopes: Array,
    baseUrl: String,
    newToken: Object,
});

const scopeHelp = {
    domains: 'Create, list, switch off and delete domains',
    mailboxes: 'Create mailboxes, change password and quota, delete',
    users: 'Create users and attach them to mailboxes',
};

const when = (iso) => (iso ? new Date(iso).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' }) : 'Never');

const createOpen = ref(false);
const form = useForm({ name: '', scopes: [] });

function submit() {
    form.submit(ApiTokenController.store(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            createOpen.value = false;
        },
    });
}

// The new token comes once, with the redirect after creation. It is closed for good with the dialog.
const shownToken = ref(null);
watch(() => props.newToken, (value) => {
    if (value) shownToken.value = value;
}, { immediate: true });

async function copy(text) {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
        } else {
            const area = document.createElement('textarea');
            area.value = text;
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }
        toast.success('Copied');
    } catch {
        toast.error('Could not copy, select the text and copy it by hand');
    }
}

const example = computed(() => `curl ${props.baseUrl}/domains \\\n  -H "Authorization: Bearer <token>"`);

const zones = computed(() => buildZones(props.baseUrl));

const deleteTarget = ref(null);

function confirmDelete() {
    router.delete(ApiTokenController.destroy(deleteTarget.value.id), {
        preserveScroll: true,
        onFinish: () => (deleteTarget.value = null),
    });
}
</script>

<template>
    <AppLayout>
        <Head title="API access" />
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold">API access</h2>
                <p class="text-sm text-muted-foreground">Tokens for other applications that manage domains, mailboxes and users through the REST API. Each token gets only the zones it needs.</p>
            </div>
            <Button class="w-full sm:w-auto" @click="createOpen = true">
                <PlusIcon class="size-4" />
                New token
            </Button>
        </div>

        <div class="mb-6 rounded-xl border bg-card p-4">
            <p class="text-sm font-medium">Address</p>
            <div class="mt-1 flex items-center gap-2">
                <code class="min-w-0 flex-1 break-all rounded bg-muted px-2 py-1 text-xs">{{ baseUrl }}</code>
                <Button variant="outline" size="icon-sm" aria-label="Copy address" @click="copy(baseUrl)">
                    <CopyIcon class="size-4" />
                </Button>
            </div>
            <pre class="mt-3 overflow-x-auto rounded bg-muted p-2 text-xs">{{ example }}</pre>
        </div>

        <div class="rounded-xl border bg-card">
            <!-- Phones: one card per token -->
            <ul class="divide-y sm:hidden">
                <li v-for="token in tokens" :key="token.id" class="space-y-3 p-4">
                    <div class="min-w-0 space-y-1.5">
                        <p class="break-all text-sm font-medium">{{ token.name }}</p>
                        <div class="flex flex-wrap gap-1">
                            <Badge v-for="scope in token.scopes" :key="scope" variant="secondary">{{ scope }}</Badge>
                        </div>
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted-foreground">
                            <span class="font-mono">mst_••••{{ token.token_hint }}</span>
                            <span>Last used: {{ when(token.last_used_at) }}</span>
                        </p>
                    </div>
                    <div class="flex justify-end">
                        <Button variant="ghost" size="icon-sm" aria-label="Revoke" @click="deleteTarget = token">
                            <Trash2Icon class="size-4 text-destructive" />
                        </Button>
                    </div>
                </li>
                <li v-if="tokens.length === 0" class="p-6 text-center text-sm text-muted-foreground">No tokens yet.</li>
            </ul>

            <Table class="hidden sm:table">
                <TableHeader>
                    <TableRow>
                        <TableHead>Name</TableHead>
                        <TableHead>Zones</TableHead>
                        <TableHead>Token</TableHead>
                        <TableHead class="hidden md:table-cell">Last used</TableHead>
                        <TableHead></TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="token in tokens" :key="token.id">
                        <TableCell class="whitespace-normal break-all font-medium">{{ token.name }}</TableCell>
                        <TableCell class="whitespace-normal">
                            <div class="flex flex-wrap gap-1">
                                <Badge v-for="scope in token.scopes" :key="scope" variant="secondary">{{ scope }}</Badge>
                            </div>
                        </TableCell>
                        <TableCell class="font-mono text-muted-foreground">mst_••••{{ token.token_hint }}</TableCell>
                        <TableCell class="hidden text-muted-foreground md:table-cell">{{ when(token.last_used_at) }}</TableCell>
                        <TableCell class="whitespace-nowrap text-right">
                            <Button variant="ghost" size="icon-sm" title="Revoke" @click="deleteTarget = token">
                                <Trash2Icon class="size-4 text-destructive" />
                            </Button>
                        </TableCell>
                    </TableRow>
                    <TableEmpty v-if="tokens.length === 0" :colspan="5">No tokens yet.</TableEmpty>
                </TableBody>
            </Table>
        </div>

        <section class="mt-8">
            <h3 class="text-lg font-semibold">Documentation</h3>
            <p class="mb-4 text-sm text-muted-foreground">REST API, JSON in and out. A typical order: create a domain, then a mailbox on it, then a user with that mailbox.</p>

            <Tabs default-value="general">
                <TabsList class="h-auto flex-wrap">
                    <TabsTrigger value="general">General</TabsTrigger>
                    <TabsTrigger v-for="zone in zones" :key="zone.id" :value="zone.id">{{ zone.title }}</TabsTrigger>
                </TabsList>

                <TabsContent value="general" class="mt-4 space-y-4 rounded-xl border bg-card p-4 text-sm">
                    <div class="space-y-1">
                        <p class="font-medium">Authentication</p>
                        <p class="text-muted-foreground">Send the token in every request. Add <code class="rounded bg-muted px-1">Accept: application/json</code> so errors come as JSON.</p>
                        <pre class="overflow-x-auto rounded bg-muted p-2 text-xs">Authorization: Bearer mst_xxxxxxxx</pre>
                    </div>
                    <div class="space-y-1">
                        <p class="font-medium">Zones</p>
                        <p class="text-muted-foreground">A token works only in the zones chosen when it was made: <code class="rounded bg-muted px-1">domains</code>, <code class="rounded bg-muted px-1">mailboxes</code>, <code class="rounded bg-muted px-1">users</code>. Inside a zone it can do everything listed on its tab, on all domains and mailboxes.</p>
                    </div>
                    <div class="space-y-1">
                        <p class="font-medium">Responses</p>
                        <ul class="list-disc space-y-1 pl-5 text-muted-foreground">
                            <li>One item comes as <code class="rounded bg-muted px-1">{ "data": { ... } }</code>, creation answers 201.</li>
                            <li>Lists come as <code class="rounded bg-muted px-1">data</code> with <code class="rounded bg-muted px-1">links</code> and <code class="rounded bg-muted px-1">meta</code>. Use <code class="rounded bg-muted px-1">?page=2</code> and <code class="rounded bg-muted px-1">?per_page=</code> (1 to 100, default 25).</li>
                            <li>Delete answers 204 with an empty body.</li>
                            <li>The password of a mailbox or user is never returned.</li>
                        </ul>
                    </div>
                    <div class="space-y-1">
                        <p class="font-medium">Errors</p>
                        <div class="overflow-hidden rounded-lg border">
                            <Table>
                                <TableBody>
                                    <TableRow v-for="[code, text] in errors" :key="code">
                                        <TableCell class="w-16 font-mono">{{ code }}</TableCell>
                                        <TableCell class="whitespace-normal text-muted-foreground">{{ text }}</TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                        <pre class="overflow-x-auto rounded bg-muted p-2 text-xs">{
  "message": "The email has already been taken.",
  "errors": { "email": ["The email has already been taken."] }
}</pre>
                    </div>
                </TabsContent>

                <TabsContent v-for="zone in zones" :key="zone.id" :value="zone.id" class="mt-4 space-y-5 rounded-xl border bg-card p-4 text-sm">
                    <p class="text-muted-foreground">{{ zone.intro }}</p>

                    <div class="overflow-hidden rounded-lg border">
                        <Table>
                            <TableBody>
                                <TableRow v-for="[method, path, note] in zone.endpoints" :key="method + path">
                                    <TableCell class="w-20 font-mono text-xs font-semibold">{{ method }}</TableCell>
                                    <TableCell class="whitespace-normal break-all font-mono text-xs">/api/v1{{ path }}</TableCell>
                                    <TableCell class="hidden whitespace-normal text-muted-foreground md:table-cell">{{ note }}</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>

                    <div v-for="group in zone.fields" :key="group.title" class="space-y-1.5">
                        <p class="font-mono text-xs font-medium">{{ group.title }}</p>
                        <ul class="divide-y rounded-lg border">
                            <li v-for="[name, type, required, text] in group.items" :key="name" class="flex flex-col gap-0.5 px-3 py-2 sm:flex-row sm:gap-3">
                                <span class="shrink-0 sm:w-40">
                                    <span class="font-mono text-xs font-medium">{{ name }}</span>
                                    <span class="ml-1.5 text-xs text-muted-foreground">{{ type }}</span>
                                    <Badge v-if="required" variant="secondary" class="ml-1.5">required</Badge>
                                </span>
                                <span class="text-muted-foreground">{{ text }}</span>
                            </li>
                        </ul>
                    </div>

                    <div v-for="example in zone.examples" :key="example.title" class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-medium">{{ example.title }}</p>
                            <Button variant="ghost" size="icon-sm" aria-label="Copy the command" @click="copy(example.code)">
                                <CopyIcon class="size-4" />
                            </Button>
                        </div>
                        <pre class="overflow-x-auto rounded bg-muted p-2 text-xs">{{ example.code }}</pre>
                        <pre v-if="example.response" class="overflow-x-auto rounded bg-muted p-2 text-xs">{{ example.response }}</pre>
                    </div>
                </TabsContent>
            </Tabs>
        </section>

        <Dialog v-model:open="createOpen">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>New token</DialogTitle>
                    <DialogDescription>Choose the zones this application needs. The token is shown once after you create it.</DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="submit">
                    <div class="space-y-1.5">
                        <Label for="token-name">Name</Label>
                        <Input id="token-name" v-model="form.name" placeholder="Billing app" autofocus required />
                        <p v-if="form.errors.name" class="text-sm text-destructive">{{ form.errors.name }}</p>
                    </div>
                    <div class="space-y-2">
                        <Label>Zones</Label>
                        <label v-for="scope in scopes" :key="scope" class="flex cursor-pointer items-start gap-2 text-sm">
                            <input v-model="form.scopes" type="checkbox" :value="scope" class="mt-1 size-4" />
                            <span>
                                <span class="font-medium">{{ scope }}</span>
                                <span class="block text-xs text-muted-foreground">{{ scopeHelp[scope] }}</span>
                            </span>
                        </label>
                        <p v-if="form.errors.scopes" class="text-sm text-destructive">{{ form.errors.scopes }}</p>
                    </div>
                    <DialogFooter>
                        <Button type="submit" :disabled="form.processing">Create token</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog :open="shownToken !== null" @update:open="(v) => !v && (shownToken = null)">
            <DialogContent v-if="shownToken">
                <DialogHeader>
                    <DialogTitle>Token {{ shownToken.name }}</DialogTitle>
                    <DialogDescription>Copy it now. It is not shown again, if it is lost make a new one.</DialogDescription>
                </DialogHeader>
                <div class="flex items-center gap-2">
                    <code class="min-w-0 flex-1 break-all rounded bg-muted px-2 py-2 text-xs">{{ shownToken.value }}</code>
                    <Button variant="outline" size="icon-sm" aria-label="Copy token" @click="copy(shownToken.value)">
                        <CopyIcon class="size-4" />
                    </Button>
                </div>
                <DialogFooter>
                    <Button @click="shownToken = null">Done</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <AlertDialog :open="deleteTarget !== null" @update:open="(v) => !v && (deleteTarget = null)">
            <AlertDialogContent v-if="deleteTarget">
                <AlertDialogHeader>
                    <AlertDialogTitle>Revoke the token {{ deleteTarget.name }}?</AlertDialogTitle>
                    <AlertDialogDescription>
                        The application that uses it gets 401 right away. This cannot be undone, make a new token if it is needed again.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <Button variant="destructive" @click="confirmDelete">Revoke</Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    </AppLayout>
</template>
