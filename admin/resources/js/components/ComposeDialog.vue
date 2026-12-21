<script setup>
import WebmailController from '@/actions/App/Http/Controllers/WebmailController';
import { ref, computed, watch, onBeforeUnmount, onMounted } from 'vue';
import { toast } from 'vue-sonner';
import { PaperclipIcon, XIcon, SendIcon, SaveIcon, CalendarClockIcon } from '@lucide/vue';
import { fetchJson } from '../fetchJson';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Dialog, DialogContent, DialogDescription, DialogTitle } from '@/components/ui/dialog';
import RecipientInput from '@/components/RecipientInput.vue';
import ContactSuggestions from '@/components/ContactSuggestions.vue';
import MailboxAvatar from '@/components/MailboxAvatar.vue';
import { useContactSuggest } from '@/lib/contacts';
import RichTextEditor from '@/components/RichTextEditor.vue';

// Mounted fresh for every message (the parent keys it), so the form always starts from `initial`.
const props = defineProps({
    // { to, subject, body, cc, bcc, inReplyTo, draftId, forward } from WebmailController@compose
    initial: { type: Object, default: () => ({}) },
    canSchedule: { type: Boolean, default: false },
    // The mailbox signature (HTML), added below what is written and above a quoted message.
    signature: { type: String, default: null },
});

// close: the dialog is gone; sent: a message was scheduled, so the list is stale; queue: the message to send (the page sends it after the Undo time);
// draft: a draft was saved, which also changes the Drafts folder.
const emit = defineEmits(['close', 'sent', 'draft', 'queue']);

// Mailboxes of the same domains, offered as suggestions. A failed load only means no suggestions.
const contacts = ref([]);
// Forwarding: the original's attachments are downloaded and attached like files the user picked.
const loadingForward = ref(Boolean(props.initial.forward?.attachments?.length));

async function loadForwardAttachments() {
    const { uid, folder, attachments: list } = props.initial.forward ?? {};
    if (! list?.length) return;

    try {
        for (const a of list) {
            const response = await fetch(`/webmail/messages/${uid}/attachments/${encodeURIComponent(a.id)}?folder=${encodeURIComponent(folder ?? 'INBOX')}`, { credentials: 'same-origin' });
            if (! response.ok) throw new Error(a.name);
            const blob = await response.blob();
            addAttachments([new File([blob], a.name, { type: a.content_type || blob.type })]);
        }
    } catch (e) {
        toast.error(`Could not attach ${e.message} from the original message`);
    } finally {
        loadingForward.value = false;
    }
}

onMounted(async () => {
    loadForwardAttachments();

    try {
        contacts.value = (await fetchJson('/webmail/contacts')).contacts ?? [];
    } catch {
        contacts.value = [];
    }
});

const to = ref(props.initial.to ?? '');
const toContact = computed(() => {
    const address = to.value.trim().toLowerCase();
    return address ? contacts.value.find((c) => c.name && c.email.toLowerCase() === address) ?? null : null;
});
const toInput = ref(null);
const toSuggest = useContactSuggest({
    contacts,
    query: to,
    onPick(contact) { to.value = contact.email; },
});
const ccList = ref([...(props.initial.cc ?? [])]);
const bccList = ref([...(props.initial.bcc ?? [])]);
const showCc = ref(ccList.value.length > 0);
const showBcc = ref(bccList.value.length > 0);
const ccRef = ref(null);
const bccRef = ref(null);
const subject = ref(props.initial.subject ?? '');
// A draft or a message that came back from "Undo" already has its signature (or none on purpose).
function withSignature(html) {
    if (! props.signature || props.initial.draftId || props.initial.noSignature) return html;

    const block = `<p></p>${props.signature}`;

    // Replies and forwards start with an empty paragraph, the signature goes right after it, above the quote.
    return html.startsWith('<p></p>') ? `<p></p>${block}${html.slice('<p></p>'.length)}` : `${block}${html}`;
}

const body = ref(withSignature(props.initial.body ?? ''));
const inReplyTo = props.initial.inReplyTo ?? null;
const attachments = ref([]);

// Back from "Undo": the files that were attached come back too.
for (const a of props.initial.restoreAttachments ?? []) {
    const bytes = Uint8Array.from(atob(a.content), (c) => c.charCodeAt(0));
    attachments.value.push({ file: new File([bytes], a.name, { type: a.contentType }), name: a.name, size: bytes.length });
}
const sending = ref(false);
const draftId = ref(props.initial.draftId ?? null);
const savingDraft = ref(false);
const draftSavedAt = ref(null);
const scheduling = ref(false);
const sendAt = ref('');

// `datetime-local` wants local time in this exact shape.
function localInputValue(date) {
    const pad = (n) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

const minSendAt = () => localInputValue(new Date(Date.now() + 60_000));

const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
const now = ref(new Date());
const clock = setInterval(() => { now.value = new Date(); }, 15_000);

const currentTime = computed(() => now.value.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
const scheduledFor = computed(() => sendAt.value
    ? new Date(sendAt.value).toLocaleString([], { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
    : null);

function openScheduler() {
    if (! sendAt.value) {
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        tomorrow.setHours(9, 0, 0, 0);
        sendAt.value = localInputValue(tomorrow);
    }
    scheduling.value = ! scheduling.value;
}

let lastSaved = JSON.stringify([to.value, subject.value, body.value, ccList.value, bccList.value]);
let autosaveTimer;

function draftSnapshot() {
    return JSON.stringify([to.value, subject.value, body.value, ccList.value, bccList.value]);
}

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

// A message has some content when the editor holds text or an image, or a file is attached.
// A message has some content when the editor holds text or an image, or a file is attached.
// The signature does not count: a message with nothing but a signature is empty.
const plainText = (html) => (html ?? '').replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').replace(/\s+/g, ' ').trim();
const imageCount = (html) => (String(html ?? '').match(/<img\b/gi) ?? []).length;

function hasContent() {
    const html = body.value ?? '';
    const written = plainText(html).replace(plainText(props.signature), '').trim();

    return written !== '' || imageCount(html) > imageCount(props.signature) || attachments.value.length > 0;
}

// To is required for every action. The subject is optional. Sending or scheduling also needs a message (a draft does not).
function validate({ silent = false, needContent = false } = {}) {
    let message = null;
    let field = null;

    if (! EMAIL.test(to.value.trim())) {
        message = to.value.trim() ? 'Enter a valid recipient address' : 'Recipient (To) is required';
        field = 'compose-to';
    } else if (needContent && ! hasContent()) {
        message = 'Write a message or attach a file';
        field = 'compose-editor';
    }

    if (message && ! silent) {
        toast.error(message);
        (document.getElementById(field) ?? document.querySelector('.ProseMirror'))?.focus();
    }

    return ! message;
}

async function saveDraft({ silent = false } = {}) {
    if (savingDraft.value || sending.value) return;
    if (! validate({ silent })) return;
    const snapshot = draftSnapshot();
    if (silent && snapshot === lastSaved) return;
    savingDraft.value = true;
    try {
        const data = await fetchJson(WebmailController.saveDraft(), {
            body: {
                to: to.value,
                cc: ccList.value,
                bcc: bccList.value,
                subject: subject.value,
                body: body.value,
                in_reply_to: inReplyTo,
                draft_id: draftId.value,
            },
        });
        draftId.value = data.draft_id;
        lastSaved = snapshot;
        draftSavedAt.value = new Date();
        emit('draft');
        if (! silent) toast.success('Draft saved');
    } catch (e) {
        if (! silent) toast.error(e.message);
    } finally {
        savingDraft.value = false;
    }
}

// Autosave a few seconds after the last edit, but only once there is something to keep.
watch([to, subject, body, ccList, bccList], () => {
    clearTimeout(autosaveTimer);
    if (! validate({ silent: true })) return;
    autosaveTimer = setTimeout(() => saveDraft({ silent: true }), 5000);
}, { deep: true });

onBeforeUnmount(() => {
    clearTimeout(autosaveTimer);
    clearInterval(clock);
});

// Closing a recipient row also drops its addresses, so nothing hidden is ever sent.
function closeCc() {
    showCc.value = false;
    ccList.value = [];
}

function closeBcc() {
    showBcc.value = false;
    bccList.value = [];
}

function fileToDataUrl(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });
}

function addAttachments(files) {
    for (const file of files) {
        attachments.value.push({ file, name: file.name, size: file.size });
    }
}

function removeAttachment(index) {
    attachments.value.splice(index, 1);
}

function formatSize(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

async function buildPayload() {
    ccRef.value?.commit();
    bccRef.value?.commit();
    clearTimeout(autosaveTimer);

    const encodedAttachments = await Promise.all(attachments.value.map(async (a) => ({
        name: a.name,
        contentType: a.file.type || 'application/octet-stream',
        content: (await fileToDataUrl(a.file)).split(',')[1],
    })));

    return {
        to: to.value,
        cc: ccList.value,
        bcc: bccList.value,
        subject: subject.value,
        body: body.value,
        in_reply_to: inReplyTo,
        draft_id: draftId.value,
        attachments: encodedAttachments,
    };
}

async function schedule() {
    if (! sendAt.value || ! validate({ needContent: true })) return;
    sending.value = true;
    try {
        const payload = await buildPayload();
        payload.send_at = new Date(sendAt.value).toISOString();
        await fetchJson(WebmailController.schedule(), { body: payload });
        toast.success('Message scheduled');
        emit('sent');
        emit('close');
    } catch (e) {
        toast.error(e.message);
    } finally {
        sending.value = false;
    }
}

async function send() {
    if (! validate({ needContent: true })) return;
    sending.value = true;
    try {
        // The page sends it after a few seconds, so there is time to take it back (Undo).
        emit('queue', await buildPayload());
    } catch (e) {
        toast.error(e.message);
    } finally {
        sending.value = false;
    }
}

function close() {
    if (sending.value) return;
    emit('close');
}
</script>

<template>
    <Dialog :open="true" @update:open="(open) => { if (! open) close(); }">
        <!-- Esc and clicks outside are ignored on purpose: a stray key or click must not throw away a message. -->
        <DialogContent
            :show-close-button="false"
            class="flex max-h-[calc(100dvh-2rem)] flex-col gap-0 overflow-hidden p-0 sm:max-w-3xl"
            @escape-key-down.prevent
            @pointer-down-outside.prevent
            @interact-outside.prevent
        >
            <div class="flex items-center gap-3 border-b px-4 py-3">
                <DialogTitle class="text-base font-semibold">{{ initial.forward ? 'Forward' : inReplyTo ? 'Reply' : 'New message' }}</DialogTitle>
                <DialogDescription class="sr-only">Write and send a message from this mailbox.</DialogDescription>
                <p class="ml-auto text-xs text-muted-foreground">
                    <template v-if="savingDraft">Saving...</template>
                    <template v-else-if="draftSavedAt">Draft saved {{ draftSavedAt.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) }}</template>
                </p>
                <Button variant="ghost" size="icon-sm" title="Close" aria-label="Close" :disabled="sending" @click="close">
                    <XIcon class="size-4" />
                </Button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto">
                <div class="flex items-center gap-3 border-b px-4 py-1.5">
                    <label for="compose-to" class="w-14 shrink-0 text-sm text-muted-foreground">To<span class="ml-0.5 text-destructive" aria-hidden="true">*</span></label>
                    <div class="relative min-w-0 flex-1">
                        <button
                            v-if="toContact && ! toSuggest.focused.value"
                            type="button"
                            class="flex max-w-full items-center gap-2 py-1.5 text-left"
                            :title="`${toContact.name} <${toContact.email}>`"
                            @click="toInput?.focus()"
                        >
                            <MailboxAvatar :email="toContact.email" :name="toContact.name" size="xs" />
                            <span class="truncate text-sm font-medium">{{ toContact.name }}</span>
                            <span class="truncate text-xs text-muted-foreground">{{ toContact.email }}</span>
                        </button>
                        <input
                            id="compose-to"
                            ref="toInput"
                            v-model="to"
                            type="text"
                            inputmode="email"
                            required
                            aria-required="true"
                            autocapitalize="off"
                            autocomplete="off"
                            placeholder="name@example.com"
                            class="w-full bg-transparent py-2 text-sm outline-none placeholder:text-muted-foreground"
                            :class="toContact && ! toSuggest.focused.value ? 'sr-only' : ''"
                            @focus="toSuggest.onFocus"
                            @blur="toSuggest.onBlur"
                            @keydown="toSuggest.onKeydown"
                        />
                        <ContactSuggestions :items="toSuggest.items.value" :active="toSuggest.active.value" @pick="toSuggest.pick" @hover="(i) => (toSuggest.active.value = i)" />
                    </div>
                    <div class="flex shrink-0 gap-1 text-xs">
                        <button
                            v-if="! showCc"
                            type="button"
                            class="rounded-full px-2.5 py-1 text-muted-foreground transition hover:bg-accent hover:text-foreground"
                            @click="showCc = true"
                        >Cc</button>
                        <button
                            v-if="! showBcc"
                            type="button"
                            class="rounded-full px-2.5 py-1 text-muted-foreground transition hover:bg-accent hover:text-foreground"
                            @click="showBcc = true"
                        >Bcc</button>
                    </div>
                </div>

                <div v-if="showCc" class="flex items-start gap-3 border-b px-4 py-1.5">
                    <label for="compose-cc" class="w-14 shrink-0 py-2 text-sm text-muted-foreground">Cc</label>
                    <RecipientInput id="compose-cc" ref="ccRef" v-model="ccList" :contacts="contacts" placeholder="Add Cc recipients" class="py-1" />
                    <button type="button" class="mt-1.5 shrink-0 rounded-full p-1 text-muted-foreground transition hover:bg-accent hover:text-foreground" title="Remove Cc" aria-label="Remove Cc" @click="closeCc">
                        <XIcon class="size-4" />
                    </button>
                </div>

                <div v-if="showBcc" class="flex items-start gap-3 border-b px-4 py-1.5">
                    <label for="compose-bcc" class="w-14 shrink-0 py-2 text-sm text-muted-foreground">Bcc</label>
                    <RecipientInput id="compose-bcc" ref="bccRef" v-model="bccList" :contacts="contacts" placeholder="Hidden recipients" class="py-1" />
                    <button type="button" class="mt-1.5 shrink-0 rounded-full p-1 text-muted-foreground transition hover:bg-accent hover:text-foreground" title="Remove Bcc" aria-label="Remove Bcc" @click="closeBcc">
                        <XIcon class="size-4" />
                    </button>
                </div>

                <div class="flex items-center gap-3 border-b px-4 py-1.5">
                    <label for="compose-subject" class="w-14 shrink-0 text-sm text-muted-foreground">Subject</label>
                    <input
                        id="compose-subject"
                        v-model="subject"
                        type="text"
                        class="min-w-0 flex-1 bg-transparent py-2 text-sm font-medium outline-none"
                    />
                </div>

                <div class="space-y-3 p-3 sm:p-4">
                    <RichTextEditor v-model="body" />

                    <div class="flex flex-wrap items-center gap-2">
                        <label class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs text-muted-foreground transition hover:bg-accent hover:text-foreground">
                            <PaperclipIcon class="size-3.5" />
                            Attach files
                            <input
                                type="file"
                                multiple
                                class="hidden"
                                @change="(e) => { addAttachments(Array.from(e.target.files ?? [])); e.target.value = ''; }"
                            />
                        </label>
                        <Badge v-for="(a, index) in attachments" :key="index" variant="secondary" class="max-w-full gap-1.5 py-1.5">
                            <span class="truncate">{{ a.name }}</span>
                            <span class="shrink-0 text-muted-foreground">({{ formatSize(a.size) }})</span>
                            <button type="button" class="shrink-0" @click="removeAttachment(index)">
                                <XIcon class="size-3" />
                            </button>
                        </Badge>
                    </div>

                    <div v-if="scheduling" class="flex flex-wrap items-end gap-3 rounded-xl border bg-muted/30 p-3">
                        <div class="w-full space-y-1.5 sm:w-auto">
                            <Label for="compose-send-at">Send at</Label>
                            <Input id="compose-send-at" v-model="sendAt" type="datetime-local" :min="minSendAt()" class="w-full sm:w-56" />
                        </div>
                        <Button :disabled="sending || ! sendAt" class="w-full gap-2 sm:w-auto" @click="schedule">
                            <CalendarClockIcon class="size-4" />
                            {{ sending ? 'Scheduling...' : 'Schedule send' }}
                        </Button>
                        <dl class="flex basis-full flex-wrap gap-x-5 gap-y-1 text-xs text-muted-foreground">
                            <div class="flex gap-1">
                                <dt>Current time zone:</dt>
                                <dd class="text-foreground">{{ timeZone }}, {{ currentTime }}</dd>
                            </div>
                            <div v-if="scheduledFor" class="flex gap-1">
                                <dt>Scheduled for:</dt>
                                <dd class="font-medium text-foreground">{{ scheduledFor }}</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between gap-2 border-t bg-muted/20 px-3 py-3 sm:px-4">
                <div class="flex items-center gap-1">
                    <Button v-if="canSchedule" variant="ghost" size="sm" :disabled="sending || loadingForward" class="gap-2 max-sm:size-11" title="Send later" @click="validate({ needContent: true }) && openScheduler()">
                        <CalendarClockIcon class="size-4 max-sm:size-6" />
                        <span class="hidden sm:inline">Send later</span>
                    </Button>
                    <Button variant="ghost" size="sm" :disabled="savingDraft || sending" class="gap-2 max-sm:size-11" title="Save draft" @click="saveDraft()">
                        <SaveIcon class="size-4 max-sm:size-6" />
                        <span class="hidden sm:inline">Save draft</span>
                    </Button>
                </div>
                <Button :disabled="sending || loadingForward" class="gap-2 rounded-full px-5" :title="loadingForward ? 'Attaching files from the original message...' : undefined" @click="send">
                    <SendIcon class="size-4" />
                    {{ sending ? 'Sending...' : 'Send' }}
                </Button>
            </div>
        </DialogContent>
    </Dialog>
</template>
