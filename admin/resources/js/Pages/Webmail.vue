<script setup>
import { Head } from '@inertiajs/vue3';
import WebmailController from '@/actions/App/Http/Controllers/WebmailController';
import MailboxController from '@/actions/App/Http/Controllers/MailboxController';
import { ref, computed, watch, nextTick, onMounted, onBeforeUnmount, defineAsyncComponent } from 'vue';
import { Link } from '@inertiajs/vue3';
import { createReusableTemplate } from '@vueuse/core';
import { toast } from 'vue-sonner';
import {
    PenSquareIcon, RefreshCwIcon, ReplyIcon, Trash2Icon, FolderPlusIcon, FolderIcon,
    InboxIcon, SendIcon, ShieldAlertIcon, XIcon, SearchIcon, ChevronRightIcon, MailIcon,
    EraserIcon, PaperclipIcon, ArrowLeftIcon, FileTextIcon, ClockIcon, LayersIcon, XCircleIcon, ContactIcon, ForwardIcon, StarIcon, ShieldCheckIcon, SettingsIcon,
    MailOpenIcon, FolderInputIcon, MenuIcon, ArchiveIcon, ArchiveRestoreIcon, ChevronsUpDownIcon, ChevronsDownUpIcon,
} from '@lucide/vue';
import AppLayout from '../Layouts/AppLayout.vue';
// Loaded on first use: it pulls in the rich text editor, which the inbox itself does not need.
const ComposeDialog = defineAsyncComponent(() => import('@/components/ComposeDialog.vue'));
const ContactsDialog = defineAsyncComponent(() => import('@/components/ContactsDialog.vue'));
const SettingsDialog = defineAsyncComponent(() => import('@/components/SettingsDialog.vue'));
import { fetchJson } from '../fetchJson';
import { sanitizeEmail } from '@/lib/sanitizeEmail';
import EmailBody from '@/components/EmailBody.vue';
import { avatarClass } from '@/lib/avatar';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
    DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter,
} from '@/components/ui/dialog';
import {
    AlertDialog, AlertDialogContent, AlertDialogHeader, AlertDialogTitle,
    AlertDialogDescription, AlertDialogFooter, AlertDialogCancel,
} from '@/components/ui/alert-dialog';

const props = defineProps({
    email: String,
    canSchedule: Boolean,
    // HTML added to new messages, replies and forwards
    signature: { type: String, default: null },
    swipe: { type: Object, default: () => ({ right: 'delete', left: 'unread' }) },
});

const signature = ref(props.signature);
const swipeSettings = ref({ ...props.swipe });

const FOLDER_ICONS = {
    INBOX: InboxIcon,
    Sent: SendIcon,
    Junk: ShieldAlertIcon,
    Trash: Trash2Icon,
    Archive: ArchiveIcon,
    Drafts: FileTextIcon,
    __SCHEDULED__: ClockIcon,
    __ALL__: LayersIcon,
    __STARRED__: StarIcon,
};

const SCHEDULED = '__SCHEDULED__';
// Folders holding mail we wrote: show who it went to, not ourselves.
const OUTGOING = ['Sent', 'Drafts', SCHEDULED];

function folderIcon(path) {
    return FOLDER_ICONS[path] ?? FolderIcon;
}

function extractEmail(address) {
    const match = address?.match(/<([^>]+)>/);
    return match ? match[1] : (address ?? '');
}

// Names from the address book (and mailboxes of this server), by lower-case address. A saved name wins over the one in the message header.
const contactNames = ref(new Map());

async function loadContactNames() {
    try {
        const data = await fetchJson('/webmail/contacts');
        contactNames.value = new Map((data.contacts ?? []).filter((c) => c.name).map((c) => [c.email.toLowerCase(), c.name]));
    } catch {
        // Without the address book the names from the message headers are shown.
    }
}

function knownName(address) {
    return contactNames.value.get(extractEmail(address).trim().toLowerCase()) ?? null;
}

// The recipient as shown under a message: a known name, else the address.
function recipientLabel(address) {
    return knownName(address) ?? (extractEmail(address) || '—');
}

function senderName(address) {
    const known = knownName(address);
    if (known) return known;

    const name = address?.match(/^"?([^"<]+?)"?\s*</)?.[1]?.trim();
    return name || extractEmail(address) || '(unknown)';
}

function counterpart(item) {
    return OUTGOING.includes(item.folder) ? item.to : item.from;
}

function counterpartName(item) {
    const address = counterpart(item);
    if (! address && OUTGOING.includes(item.folder)) return '(no recipient)';
    return senderName(address);
}

function itemDate(item) {
    return item.send_at
        ? new Date(item.send_at).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' })
        : item.date;
}

// "today", "3 days ago", later "2 months ago": counted in calendar days of the user's time zone.
function agoLabel(item) {
    if (! item.timestamp) return '';

    const startOfDay = (date) => new Date(date.getFullYear(), date.getMonth(), date.getDate());
    const days = Math.round((startOfDay(new Date()) - startOfDay(new Date(item.timestamp * 1000))) / 86_400_000);
    const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'} ago`;

    if (days <= 0) return 'today';
    if (days < 60) return plural(days, 'day');
    if (days < 730) return plural(Math.floor(days / 30), 'month');

    return plural(Math.floor(days / 365), 'year');
}

function initials(address) {
    const source = senderName(address);
    const parts = source.split(/\s+/).filter(Boolean);
    return parts.length > 1
        ? (parts[0][0] + parts[1][0]).toUpperCase()
        : source.slice(0, 2).toUpperCase();
}

function avatarColor(address) {
    return avatarClass(extractEmail(address) || address);
}

const DEFAULT_FOLDERS = [{ name: 'INBOX', label: 'Inbox', standard: true }];
const folders = ref(DEFAULT_FOLDERS);
const sidebarCollapsed = ref(false);
// Phones only: the folder list is a drawer that slides in from the left.
const mobileFoldersOpen = ref(false);
const [DefineThreadActions, ReuseThreadActions] = createReusableTemplate();
const currentFolder = ref('INBOX');

async function loadFolders() {
    try {
        const data = await fetchJson(WebmailController.folders());
        folders.value = data.folders.length ? data.folders : DEFAULT_FOLDERS;
    } catch (e) {
        toast.error(e.message);
    }
}

// Reloads only the unread counters, a failure here is not worth a toast.
async function refreshFolders() {
    try {
        const data = await fetchJson(WebmailController.folders());
        if (data.folders.length) folders.value = data.folders;
    } catch {
        // keep the previous counters
    }
}

// Shown next to the folder name, capped so the sidebar layout does not break.
const unreadLabel = (count) => (count > 9 ? '9+' : String(count));

function selectFolder(path) {
    currentFolder.value = path;
    mobileFoldersOpen.value = false;
    thread.value = null;
    loadMessages();
}

const creatingFolder = ref(false);
const newFolderName = ref('');
const savingFolder = ref(false);

async function createFolder() {
    savingFolder.value = true;
    try {
        await fetchJson(WebmailController.storeFolder(), { body: { name: newFolderName.value } });
        toast.success('Folder created');
        creatingFolder.value = false;
        newFolderName.value = '';
        loadFolders();
    } catch (e) {
        toast.error(e.message);
    } finally {
        savingFolder.value = false;
    }
}

const deleteFolderTarget = ref(null);
const deletingFolder = ref(false);

async function confirmDeleteFolder() {
    const target = deleteFolderTarget.value;
    if (! target) return;
    deletingFolder.value = true;
    try {
        await fetchJson(WebmailController.destroyFolder(), { body: { path: target.name } });
        toast.success('Folder deleted');
        if (currentFolder.value === target.name) {
            selectFolder('INBOX');
        }
        deleteFolderTarget.value = null;
        loadFolders();
    } catch (e) {
        toast.error(e.message);
    } finally {
        deletingFolder.value = false;
    }
}

const emptyingFolder = ref(false);
const confirmingEmpty = ref(false);

async function emptyCurrentFolder() {
    emptyingFolder.value = true;
    try {
        await fetchJson(WebmailController.emptyFolder(), { body: { path: currentFolder.value } });
        toast.success('Folder emptied');
        confirmingEmpty.value = false;
        thread.value = null;
        loadMessages();
    } catch (e) {
        toast.error(e.message);
    } finally {
        emptyingFolder.value = false;
    }
}

// ---- Drag and drop: move a message to another folder ----
// What is being dragged: the row under the pointer, or, when that row is selected, every selected conversation together.
const dragItem = ref(null);
const dragItems = ref([]);
const dragOverFolder = ref(null);

// Queued (scheduled) messages are not IMAP messages, so they cannot be moved.
const canDrag = (item) => item.folder !== SCHEDULED;

// Moving mail by dragging is for a pointer. On a phone it only gets in the way of scrolling and swiping.
const desktopQuery = typeof window !== 'undefined' ? window.matchMedia('(min-width: 1024px)') : null;
const dragEnabled = ref(desktopQuery?.matches ?? true);
const onDesktopChange = (e) => (dragEnabled.value = e.matches);
onMounted(() => desktopQuery?.addEventListener('change', onDesktopChange));
onBeforeUnmount(() => desktopQuery?.removeEventListener('change', onDesktopChange));

// Virtual folders (All mail, Scheduled) are views, and moving into the folder it is already in does nothing.
function canDropOn(folder) {
    return dragItems.value.length > 0 && ! folder.virtual && dragItems.value.some((i) => i.folder !== folder.name);
}

function folderState(folder) {
    if (! dragItem.value) return null;
    if (! canDropOn(folder)) return 'blocked';
    return dragOverFolder.value === folder.name ? 'over' : 'target';
}

const isDragging = (item) => dragItems.value.some((i) => i.uid === item.uid && i.folder === (item.folder ?? currentFolder.value));

// A small card that follows the pointer instead of the browser's faded copy of the row.
function dragGhost(item, count = 1) {
    const ghost = document.createElement('div');
    ghost.style.cssText = 'position:fixed;top:-300px;left:-300px;display:flex;align-items:center;gap:10px;max-width:300px;'
        + 'padding:8px 14px 8px 8px;border-radius:14px;border:1px solid var(--border);background:var(--card);'
        + 'color:var(--card-foreground);font:500 13px/1.25 Inter,system-ui,sans-serif;box-shadow:0 12px 32px rgba(0,0,0,.45)';

    const badge = document.createElement('span');
    badge.className = avatarColor(counterpart(item));
    badge.style.cssText = 'display:flex;flex:none;align-items:center;justify-content:center;width:28px;height:28px;border-radius:9999px;color:#fff;font-size:11px;font-weight:600';
    badge.textContent = initials(counterpart(item));

    // textContent only: subjects and senders are untrusted.
    const text = document.createElement('span');
    text.style.cssText = 'display:block;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap';
    text.textContent = count > 1 ? `${count} messages` : item.subject;

    ghost.append(badge, text);

    // Several messages look like a small pile.
    if (count > 1) {
        ghost.style.boxShadow = '4px 4px 0 -1px var(--card), 4px 4px 0 0 var(--border), 8px 8px 0 -1px var(--card), 8px 8px 0 0 var(--border), 0 12px 32px rgba(0,0,0,.45)';
    }
    document.body.appendChild(ghost);
    return ghost;
}

function onDragStart(event, item) {
    if (! dragEnabled.value || ! canDrag(item)) {
        event.preventDefault();
        return;
    }

    // Dragging a selected row takes the whole selection (all messages of the selected conversations).
    const own = asItem(item);
    const items = selected.value.has(threadKeyOf(item))
        ? messages.value.filter((m) => selected.value.has(threadKeyOf(m)) && m.folder !== SCHEDULED).map(asItem)
        : [own];

    dragItem.value = item;
    dragItems.value = items;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', item.subject ?? '');
    const ghost = dragGhost(item, items.length);
    event.dataTransfer.setDragImage(ghost, 18, 18);
    setTimeout(() => ghost.remove(), 0);
}

function onDragEnd() {
    dragItem.value = null;
    dragItems.value = [];
    dragOverFolder.value = null;
}

function onFolderOver(event, folder) {
    if (! canDropOn(folder)) {
        event.dataTransfer.dropEffect = 'none';
        return;
    }
    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';
    dragOverFolder.value = folder.name;
}

function onFolderLeave(event, folder) {
    // Moving between the folder's own children also fires dragleave, ignore that.
    if (event.currentTarget.contains(event.relatedTarget)) return;
    if (dragOverFolder.value === folder.name) dragOverFolder.value = null;
}

async function dropOnFolder(targetPath) {
    const items = dragItems.value;
    const target = folders.value.find((f) => f.name === targetPath);
    onDragEnd();

    if (! items.length || ! target || target.virtual) return;

    // Messages that are in that folder already stay where they are.
    const movable = items.filter((i) => i.folder !== targetPath && i.folder !== SCHEDULED);
    if (! movable.length) return;

    if (await bulk('move', movable, { to: targetPath, quiet: true })) {
        toast.success(`Moved ${movable.length > 1 ? `${movable.length} messages` : 'message'} to ${target.label}`);
        selected.value = new Set();
    }
}

const messages = ref([]);
const loadingMessages = ref(false);
const search = ref('');
const sortOrder = ref('newest');

let searchTimeout;
watch(search, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(loadMessages, 300);
});

const messageKey = (m) => `${m.folder}:${m.uid}`;
// Changes the rows show: a refresh that brings none leaves the list (and its scroll position) alone.
const listSignature = (list) => list.map((m) => `${messageKey(m)}:${m.seen ? 1 : 0}${m.flagged ? 1 : 0}${m.status ?? ''}`).join('|');

// `silent`: the background refresh, no dimming of the list and no error toast.
async function loadMessages({ silent = false } = {}) {
    if (! silent) loadingMessages.value = true;
    const folderAtStart = currentFolder.value;
    const searchAtStart = search.value;
    try {
        const query = { folder: folderAtStart };
        if (searchAtStart) {
            query.search = searchAtStart;
        }
        const data = await fetchJson(WebmailController.messages({ query }));

        // The user moved on while this was loading: this answer is for another view.
        if (folderAtStart !== currentFolder.value || searchAtStart !== search.value) return;

        const known = new Set(messages.value.map(messageKey));
        const arrived = silent && known.size
            ? data.messages.filter((m) => ! known.has(messageKey(m)) && ! m.seen && ! OUTGOING.includes(m.folder) && m.folder !== 'Junk')
            : [];

        if (listSignature(data.messages) !== listSignature(messages.value)) {
            messages.value = data.messages;
        }

        // Drop selected conversations that are gone.
        if (selected.value.size) {
            const keys = new Set(data.messages.map(threadKeyOf));
            selected.value = new Set([...selected.value].filter((k) => keys.has(k)));
        }

        if (! searchAtStart) refreshFolders();

        if (arrived.length) {
            toast(arrived.length === 1
                ? `New message from ${senderName(arrived[0].from)}`
                : `${arrived.length} new messages`, { description: arrived.length === 1 ? arrived[0].subject : undefined });
        }
    } catch (e) {
        if (! silent) toast.error(e.message);
    } finally {
        if (! silent) loadingMessages.value = false;
    }
}

// ---- Several conversations at once, the star and "this is spam" ----
const threadKeyOf = (m) => m.thread_key || `uid:${m.uid}`;
const selected = ref(new Set());
const selecting = computed(() => selected.value.size > 0);

function toggleSelect(t) {
    const next = new Set(selected.value);
    if (next.has(t.key)) next.delete(t.key); else next.add(t.key);
    selected.value = next;
}

const allSelected = computed(() => threads.value.length > 0 && threads.value.every((t) => selected.value.has(t.key)));

function toggleAll() {
    selected.value = allSelected.value ? new Set() : new Set(threads.value.map((t) => t.key));
}

const asItem = (m) => ({ uid: m.uid, folder: m.folder ?? currentFolder.value });

const BULK_DONE = {
    read: 'Marked as read',
    unread: 'Marked as unread',
    flag: 'Starred',
    unflag: 'Star removed',
    delete: 'Deleted',
    spam: 'Moved to Junk, the server learns from it',
    notspam: 'Moved to Inbox, marked as not spam',
};

async function bulk(action, items, { to = null, quiet = false } = {}) {
    // Queued (scheduled) messages only take "delete", which cancels them.
    const real = action === 'delete' ? items : items.filter((i) => i.folder !== SCHEDULED);
    if (! real.length) return false;

    try {
        await fetchJson('/webmail/messages/bulk', { method: 'POST', body: { action, items: real, to } });
    } catch (e) {
        toast.error(e.message);
        return false;
    }

    if (! quiet) toast.success(action === 'move' ? `Moved to ${folders.value.find((f) => f.name === to)?.label ?? to}` : BULK_DONE[action]);

    // A conversation that left this folder is closed.
    if (['delete', 'move', 'spam', 'notspam'].includes(action)
        && thread.value?.some((m) => real.some((i) => i.uid === m.uid && i.folder === (m.folder ?? currentFolder.value)))) {
        thread.value = null;
    }

    await loadMessages({ silent: true });

    return true;
}

async function bulkSelected(action, options = {}) {
    const items = messages.value.filter((m) => selected.value.has(threadKeyOf(m))).map(asItem);
    if (await bulk(action, items, options)) selected.value = new Set();
}

async function toggleStar(item) {
    const next = ! item.flagged;
    item.flagged = next;
    if (! await bulk(next ? 'flag' : 'unflag', [asItem(item)], { quiet: true })) item.flagged = ! next;
}

// ---- Swipe on a row (touch screens): right deletes, left toggles read / unread ----
const SWIPE_ACTION_PX = 96;
const SWIPE_MAX_PX = 160;
// dir keeps the side after the finger is lifted, so the colour stays while the row slides back.
const swipe = ref({ key: null, dx: 0, dir: 'right', dragging: false });
const swipeIdle = { key: null, dx: 0, dir: 'right', dragging: false };
let swipeStart = null;
let suppressClickUntil = 0;

function onRowClick(t) {
    if (Date.now() < suppressClickUntil) return;
    openThread(t.latest);
}

const swipeArmed = (t) => Math.abs(swipeOffset(t)) >= SWIPE_ACTION_PX;

const swipeOffset = (t) => (swipe.value.key === t.key ? swipe.value.dx : 0);

// What a swipe does depends on the folder. Trash has fixed actions (right: delete for good, left:
// restore). An action that makes no sense where the message already is (archive in Archive, anything
// but cancelling for a queued message) is turned off instead of doing something odd.
function swipeActionFor(direction, t) {
    const folder = t.latest.folder ?? currentFolder.value;

    if (folder === 'Trash') return direction === 'right' ? 'delete' : 'restore';
    if (folder === SCHEDULED) return direction === 'right' ? 'delete' : 'none';

    const action = swipeSettings.value[direction];

    return action === 'archive' && folder === 'Archive' ? 'none' : action;
}

function onSwipeStart(event, t) {
    if (event.touches.length !== 1) {
        swipeStart = null;
        return;
    }
    const point = event.touches[0];
    swipeStart = { key: t.key, x: point.clientX, y: point.clientY, locked: false };
}

function onSwipeMove(event, t) {
    if (! swipeStart || swipeStart.key !== t.key) return;
    const point = event.touches[0];
    const dx = point.clientX - swipeStart.x;
    const dy = point.clientY - swipeStart.y;

    if (! swipeStart.locked) {
        // Mostly vertical: it is a scroll, leave it alone.
        if (Math.abs(dy) > 10 && Math.abs(dy) > Math.abs(dx)) {
            swipeStart = null;
            return;
        }
        if (Math.abs(dx) < 10) return;
        swipeStart.locked = true;
    }

    // A direction set to "Nothing" does not move the row.
    const allowed = swipeActionFor(dx > 0 ? 'right' : 'left', t) !== 'none';
    const next = allowed ? Math.max(-SWIPE_MAX_PX, Math.min(SWIPE_MAX_PX, dx)) : 0;

    // A short tap of the phone when the swipe reaches the point where letting go does the action.
    if ((Math.abs(next) >= SWIPE_ACTION_PX) !== (Math.abs(swipe.value.dx) >= SWIPE_ACTION_PX)) navigator.vibrate?.(10);

    swipe.value = { key: t.key, dx: next, dir: dx > 0 ? 'right' : 'left', dragging: true };
}

function onSwipeEnd(t) {
    const { dx, dir } = swipe.value;
    const wasSwipe = swipeStart?.locked && swipe.value.key === t.key;
    swipeStart = null;

    // The row slides back, the colour behind it stays until it is home.
    swipe.value = { key: t.key, dx: 0, dir, dragging: false };
    setTimeout(() => {
        if (swipe.value.key === t.key && ! swipe.value.dragging) swipe.value = { ...swipeIdle };
    }, 250);

    if (! wasSwipe) return;

    // The browser sends a click after the finger lifts, that must not open the message.
    suppressClickUntil = Date.now() + 400;

    // Dragged back before the point: nothing happens, the swipe is taken back.
    if (dx >= SWIPE_ACTION_PX) runSwipeAction(swipeActionFor('right', t), t);
    else if (dx <= -SWIPE_ACTION_PX) runSwipeAction(swipeActionFor('left', t), t);
}

// How each action looks behind the row while it is dragged.
function swipeLook(action, t) {
    return {
        delete: { icon: Trash2Icon, bg: 'bg-destructive' },
        archive: { icon: ArchiveIcon, bg: 'bg-emerald-600' },
        unread: { icon: t.unread ? MailOpenIcon : MailIcon, bg: 'bg-sky-600' },
        restore: { icon: ArchiveRestoreIcon, bg: 'bg-sky-600' },
        star: { icon: StarIcon, bg: 'bg-amber-500' },
        spam: { icon: ShieldAlertIcon, bg: 'bg-orange-600' },
    }[action] ?? null;
}

const swipeLookOf = (t) => (swipe.value.key === t.key ? swipeLook(swipeActionFor(swipe.value.dir, t), t) : null);

// No easing while the finger is down, so the row follows it exactly.
const swipeTransition = (t) => (swipe.value.key === t.key && swipe.value.dragging ? 'none' : '200ms ease-out');

function runSwipeAction(action, t) {
    const items = t.items.map(asItem);
    const folder = t.latest.folder ?? currentFolder.value;

    if (action === 'delete') swipeDelete(t);
    else if (action === 'restore') restore(items);
    else if (action === 'archive') { if (folder !== 'Archive') archive(items); }
    else if (action === 'unread') bulk(t.unread ? 'read' : 'unread', items);
    else if (action === 'star') toggleStar(t.latest);
    else if (action === 'spam') bulk(folder === 'Junk' ? 'notspam' : 'spam', items);
}

function swipeDelete(t) {
    const folder = t.latest.folder ?? currentFolder.value;
    // Where a delete is final (Trash, Junk) or cancels a queued message, ask first.
    if (['Trash', 'Junk', SCHEDULED].includes(folder)) {
        deleteTarget.value = { uid: t.latest.uid, subject: t.latest.subject, folder };
        return;
    }
    bulk('delete', t.items.map(asItem));
}

// Trash does not remember where a message came from, so it goes back to the Inbox.
const restore = (items) => bulk('move', items, { to: 'INBOX' });
const threadInTrash = computed(() => thread.value?.at(-1)?.folder === 'Trash');
const archive = (items) => bulk('move', items, { to: 'Archive' });
const canArchiveThread = computed(() => thread.value && ! ['Archive', 'Trash', 'Junk', SCHEDULED].includes(thread.value.at(-1).folder));

const threadIsJunk = computed(() => thread.value?.at(-1)?.folder === 'Junk');
const canReportSpam = computed(() => thread.value && ! [...OUTGOING, '__SCHEDULED__'].includes(thread.value.at(-1).folder));

function reportSpam() {
    bulk(threadIsJunk.value ? 'notspam' : 'spam', thread.value.map(asItem));
}

// ---- Refresh in the background, and mail that was just sent with a short chance to take it back ----
const REFRESH_SECONDS = 30;
let refreshTimer;

function refreshQuietly() {
    if (document.hidden || loadingMessages.value || search.value) return;
    loadMessages({ silent: true });
}

const UNDO_SECONDS = 8;
const pendingSends = new Map();
let pendingId = 0;

function warnBeforeLeaving(event) {
    if (pendingSends.size) event.preventDefault();
}

function queueSend(payload) {
    const id = ++pendingId;
    const entry = { payload };
    pendingSends.set(id, entry);
    compose.value = null;

    const toastId = toast('Sending message...', {
        duration: UNDO_SECONDS * 1000,
        action: { label: 'Undo', onClick: () => undoSend(id) },
    });

    entry.timer = setTimeout(async () => {
        toast.dismiss(toastId);
        try {
            await fetchJson(WebmailController.send(), { body: payload });
            toast.success('Message sent');
            pendingSends.delete(id);
            loadMessages({ silent: true });
        } catch (e) {
            pendingSends.delete(id);
            toast.error(`Not sent: ${e.message}`);
            reopenFrom(payload);
        }
    }, UNDO_SECONDS * 1000);
}

function undoSend(id) {
    const entry = pendingSends.get(id);
    if (! entry) return;
    clearTimeout(entry.timer);
    pendingSends.delete(id);
    toast('Sending cancelled');
    reopenFrom(entry.payload);
}

// The compose dialog again, with everything that was in it.
function reopenFrom(payload) {
    compose.value = {
        key: ++composeKey,
        to: payload.to,
        cc: payload.cc,
        bcc: payload.bcc,
        subject: payload.subject,
        body: payload.body,
        inReplyTo: payload.in_reply_to,
        draftId: payload.draft_id,
        restoreAttachments: payload.attachments,
        noSignature: true,
    };
}

// Group the flat, newest-first message list into threads by References/In-Reply-To.
const threads = computed(() => {
    const byKey = new Map();
    for (const item of messages.value) {
        const key = item.thread_key || `uid:${item.uid}`;
        if (! byKey.has(key)) {
            byKey.set(key, { key, latest: item, items: [item], count: 1, unread: ! item.seen });
        } else {
            const t = byKey.get(key);
            t.items.push(item);
            t.count += 1;
            t.unread = t.unread || ! item.seen;
        }
    }
    const list = Array.from(byKey.values());
    return sortOrder.value === 'oldest' ? list.reverse() : list;
});

// In a conversation the latest message is open, the earlier ones show a line of their text, like in Gmail.
// A message is told apart by folder and uid: the uid alone repeats from folder to folder (Inbox 1, Sent 1).
const openKeys = ref(new Set());
const snippets = new Map();

// The first line of a collapsed message: its own text, without the quoted reply and the "On ... wrote:" line,
// with a space where a block or a line break ended, and short enough for one line.
function snippet(m) {
    const key = `${m.folder}:${m.uid}`;

    if (! snippets.has(key)) {
        const html = sanitizeEmail(m.body).replace(/<(br|\/p|\/div|\/li|\/tr|\/td|\/th|\/h[1-6])\b[^>]*>/gi, '$& ');
        const doc = new DOMParser().parseFromString(html, 'text/html');
        doc.querySelectorAll('blockquote, style, script').forEach((node) => node.remove());

        const text = (doc.body.textContent ?? '').replace(/\s+/g, ' ').trim().replace(/\bOn\b.{0,200}\bwrote:\s*$/i, '').trim();
        snippets.set(key, text.length > 140 ? `${text.slice(0, 140)}...` : text);
    }

    return snippets.get(key);
}

function toggleMessage(m) {
    const next = new Set(openKeys.value);
    const key = messageKey(m);
    if (next.has(key)) next.delete(key); else next.add(key);
    openKeys.value = next;
}

const allOpen = computed(() => !! thread.value && thread.value.every((m) => openKeys.value.has(messageKey(m))));

function toggleAllMessages() {
    openKeys.value = allOpen.value ? new Set([messageKey(thread.value.at(-1))]) : new Set(thread.value.map(messageKey));
}

// Conversations opened in the list to show their messages one by one.
const expanded = ref(new Set());

function toggleExpand(key) {
    const next = new Set(expanded.value);
    if (next.has(key)) next.delete(key); else next.add(key);
    expanded.value = next;
}

const thread = ref(null);
const loadingThread = ref(false);

async function openThread(item, { focus = false } = {}) {
    const uid = item.uid;
    const folder = item.folder ?? currentFolder.value;

    if (folder === 'Drafts') {
        openCompose({ draft_uid: uid });
        return;
    }

    loadingThread.value = true;
    try {
        const data = await fetchJson(WebmailController.show(uid, { query: { folder } }));
        thread.value = data.messages;
        openKeys.value = new Set([messageKey(data.messages.at(-1)), ...(focus ? [`${folder}:${uid}`] : [])]);
        for (const m of messages.value) {
            if (m.uid === uid && m.folder === folder) {
                m.seen = true;
            }
        }
        refreshFolders();

        // Opened from one message of the list: bring that message into view.
        if (focus) {
            await nextTick();
            document.getElementById(`message-${folder}:${uid}`)?.scrollIntoView({ block: 'start', behavior: 'smooth' });
        }
    } catch (e) {
        toast.error(e.message);
    } finally {
        loadingThread.value = false;
    }
}

async function markUnread(uid, folder) {
    try {
        await fetchJson(WebmailController.markUnread(uid, { query: { folder: folder ?? currentFolder.value } }));
        for (const item of messages.value) {
            if (item.uid === uid && item.folder === (folder ?? currentFolder.value)) {
                item.seen = false;
            }
        }
        const f = folder ?? currentFolder.value;
        if (thread.value?.some((m) => m.uid === uid && m.folder === f)) {
            thread.value = null;
        }
        refreshFolders();
    } catch (e) {
        toast.error(e.message);
    }
}

function formatSize(bytes) {
    if (! bytes) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

const deleteTarget = ref(null);
const deleting = ref(false);

async function confirmDeleteMessage() {
    const target = deleteTarget.value;
    if (! target) return;
    deleting.value = true;
    try {
        const folder = target.folder ?? currentFolder.value;
        await fetchJson(WebmailController.destroyMessage(target.uid, { query: { folder } }));
        toast.success(folder === SCHEDULED ? 'Scheduled message cancelled'
            : folder === 'Trash' || folder === 'Junk' ? 'Message deleted' : 'Moved to Trash');
        if (thread.value?.some((m) => m.uid === target.uid && m.folder === folder)) {
            thread.value = null;
        }
        deleteTarget.value = null;
        loadMessages();
    } catch (e) {
        toast.error(e.message);
    } finally {
        deleting.value = false;
    }
}

// The compose dialog. `compose` holds its prefill while it is open; a new key per
// message remounts it, so every message starts from a clean form.
const showContacts = ref(false);
const showSettings = ref(false);
const compose = ref(null);
const openingCompose = ref(false);
let composeKey = 0;

async function openCompose(query = null) {
    if (! query) {
        compose.value = { key: ++composeKey };
        return;
    }
    if (openingCompose.value) return;
    openingCompose.value = true;
    try {
        const data = await fetchJson(WebmailController.compose({ query }));
        compose.value = { ...data, key: ++composeKey };
    } catch (e) {
        toast.error(e.message);
    } finally {
        openingCompose.value = false;
    }
}

function closeCompose() {
    const draftSaved = compose.value?.draftSaved;
    compose.value = null;
    if (draftSaved) loadMessages();
}

function reply() {
    const last = thread.value?.at(-1);
    openCompose(last ? { quote_uid: last.uid, quote_folder: last.folder ?? currentFolder.value } : null);
}

function forward() {
    const last = thread.value?.at(-1);
    if (last) openCompose({ forward_uid: last.uid, quote_folder: last.folder ?? currentFolder.value });
}

// Names edited in the Contacts dialog show up at once.
watch(showContacts, (isOpen) => { if (! isOpen) loadContactNames(); });

onMounted(() => {
    loadContactNames();
    loadFolders();
    loadMessages();
    refreshTimer = setInterval(refreshQuietly, REFRESH_SECONDS * 1000);
    document.addEventListener('visibilitychange', refreshQuietly);
    window.addEventListener('beforeunload', warnBeforeLeaving);
});

onBeforeUnmount(() => {
    clearInterval(refreshTimer);
    document.removeEventListener('visibilitychange', refreshQuietly);
    window.removeEventListener('beforeunload', warnBeforeLeaving);
});
</script>

<template>
    <AppLayout>
        <Head title="Webmail" />
        <DefineThreadActions>
                                <Button variant="outline" size="sm" class="gap-2 rounded-full max-sm:h-8 max-sm:px-3 max-sm:text-xs" :disabled="openingCompose" @click="reply">
                                    <ReplyIcon class="size-4" />
                                    Reply
                                </Button>
                                <Button variant="outline" size="sm" class="gap-2 rounded-full max-sm:h-8 max-sm:px-3 max-sm:text-xs" :disabled="openingCompose" @click="forward">
                                    <ForwardIcon class="size-4" />
                                    Forward
                                </Button>
                                <Button v-if="threadInTrash" variant="outline" size="sm" class="gap-2 rounded-full max-sm:h-8 max-sm:px-3 max-sm:text-xs" @click="restore(thread.map(asItem))">
                                    <ArchiveRestoreIcon class="size-4" />
                                    Restore
                                </Button>
                                <Button v-if="canArchiveThread" variant="outline" size="sm" class="gap-2 rounded-full max-sm:h-8 max-sm:px-3 max-sm:text-xs" @click="archive(thread.map(asItem))">
                                    <ArchiveIcon class="size-4" />
                                    Archive
                                </Button>
                                <Button v-if="canReportSpam" variant="outline" size="sm" class="gap-1.5 rounded-full max-sm:h-7 max-sm:px-2.5 max-sm:text-xs" @click="reportSpam">
                                    <component :is="threadIsJunk ? ShieldCheckIcon : ShieldAlertIcon" class="size-4" />
                                    {{ threadIsJunk ? 'Not spam' : 'Spam' }}
                                </Button>
        </DefineThreadActions>
<div>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-2 sm:mb-4">
                <div class="flex min-w-0 items-center gap-2">
                    <Link :href="MailboxController.index.url()" class="rounded-full p-2 text-muted-foreground transition hover:bg-accent" title="Back to mailboxes" aria-label="Back to mailboxes">
                        <ArrowLeftIcon class="size-4" />
                    </Link>
                    <p class="min-w-0 truncate text-sm text-muted-foreground">
                        Mailbox <span class="font-medium text-foreground">{{ email }}</span>
                    </p>
                </div>
                <div class="flex gap-1 sm:gap-2">
                    <Button variant="ghost" size="sm" @click="loadMessages">
                        <RefreshCwIcon class="size-4" />
                        <span class="hidden sm:inline">Refresh</span>
                    </Button>
                    <Button size="sm" class="hidden gap-2 rounded-full px-4 md:inline-flex" @click="openCompose()">
                        <PenSquareIcon class="size-4" />
                        Compose
                    </Button>
                    <Button variant="ghost" size="sm" @click="showSettings = true">
                        <SettingsIcon class="size-4" />
                        <span class="hidden sm:inline">Settings</span>
                    </Button>
                    <Button variant="ghost" size="sm" @click="showContacts = true">
                        <ContactIcon class="size-4" />
                        <span class="hidden sm:inline">Contacts</span>
                    </Button>
                </div>
            </div>

            <Button
                v-if="! thread && ! loadingThread"
                size="lg"
                class="fixed bottom-[calc(5rem+env(safe-area-inset-bottom))] right-4 z-30 gap-2 rounded-full px-5 shadow-lg md:hidden"
                @click="openCompose()"
            >
                <PenSquareIcon class="size-4" />
                Compose
            </Button>

            <div class="flex h-[calc(100dvh-15rem)] min-h-[24rem] flex-col overflow-hidden lg:h-[75vh] lg:min-h-[32rem] lg:flex-row lg:rounded-2xl lg:border lg:bg-card">
                <div v-if="mobileFoldersOpen" class="fixed inset-0 z-[45] bg-black/50 lg:hidden" @click="mobileFoldersOpen = false" />
                <nav
                    class="fixed inset-y-0 left-0 z-50 flex w-72 max-w-[85vw] shrink-0 flex-col gap-1 overflow-y-auto border-r bg-card p-3 shadow-xl transition-transform duration-200 lg:static lg:z-auto lg:w-56 lg:translate-x-0 lg:gap-0 lg:space-y-0.5 lg:overflow-x-hidden lg:shadow-none"
                    :class="[sidebarCollapsed ? 'lg:w-16 lg:p-2' : '', mobileFoldersOpen ? 'translate-x-0' : '-translate-x-full']"
                >
                    <div class="mb-1 flex items-center justify-between px-3 py-1 lg:hidden">
                        <span class="text-sm font-semibold">Folders</span>
                        <button type="button" class="rounded-full p-1.5 text-muted-foreground transition hover:bg-accent" aria-label="Close folders" @click="mobileFoldersOpen = false">
                            <XIcon class="size-4" />
                        </button>
                    </div>
                    <button
                        @click="sidebarCollapsed = ! sidebarCollapsed"
                        class="mb-1 hidden items-center justify-center rounded-full p-2 text-muted-foreground transition hover:bg-accent lg:flex"
                        :class="sidebarCollapsed ? 'self-center' : 'self-end'"
                        :title="sidebarCollapsed ? 'Expand' : 'Collapse'"
                    >
                        <ChevronRightIcon class="size-4 transition-transform" :class="{ 'rotate-180': ! sidebarCollapsed }" />
                    </button>
                    <div
                        v-for="folder in folders"
                        :key="folder.name"
                        class="group/folder shrink-0 items-center rounded-full outline-offset-0 transition duration-150 lg:flex"
                        :class="[
                            'flex',
                            currentFolder === folder.name ? 'bg-primary/10' : 'hover:bg-accent',
                            folderState(folder) === 'target' ? 'bg-primary/5 outline-dashed outline-1 outline-primary/40' : '',
                            folderState(folder) === 'over' ? 'scale-[1.03] bg-primary/15 shadow-sm outline outline-2 outline-primary' : '',
                            folderState(folder) === 'blocked' ? 'opacity-40' : '',
                        ]"
                        @dragover="onFolderOver($event, folder)"
                        @dragleave="onFolderLeave($event, folder)"
                        @drop.prevent="dropOnFolder(folder.name)"
                    >
                        <button
                            @click="selectFolder(folder.name)"
                            :title="folder.name === '__ALL__' ? 'All mail: inbox, sent, drafts, your folders and scheduled messages (not Junk, Trash or Archive)' : folder.label"
                            class="relative flex min-w-0 flex-1 items-center gap-2.5 px-3 py-2 text-left text-sm"
                            :class="[
                                currentFolder === folder.name ? 'font-medium text-primary' : 'text-foreground/80',
                                sidebarCollapsed ? 'lg:justify-center lg:px-0' : '',
                            ]"
                        >
                            <component :is="folderIcon(folder.name)" class="size-4 shrink-0" />
                            <span class="truncate" :class="{ 'lg:hidden': sidebarCollapsed }">{{ folder.label }}</span>
                            <span
                                v-if="folder.unread > 0"
                                class="shrink-0 rounded-full bg-primary px-1.5 text-[10px] font-medium leading-4 text-primary-foreground"
                                :class="sidebarCollapsed ? 'lg:absolute lg:right-1 lg:top-0.5 lg:ml-0' : 'ml-auto'"
                                :title="`${folder.unread} unread`"
                            >{{ unreadLabel(folder.unread) }}</span>
                        </button>
                        <button
                            v-if="! folder.standard && ! sidebarCollapsed"
                            @click="deleteFolderTarget = folder"
                            class="mr-1.5 shrink-0 rounded-full p-1 text-muted-foreground transition hover:bg-background lg:opacity-0 lg:group-hover/folder:opacity-100"
                            title="Delete folder"
                        >
                            <XIcon class="size-3.5" />
                        </button>
                    </div>
                    <button
                        @click="creatingFolder = true"
                        title="New folder"
                        class="shrink-0 items-center gap-2.5 whitespace-nowrap rounded-full px-3 py-2 text-left text-sm text-muted-foreground transition hover:bg-accent lg:mt-1 lg:flex lg:w-full"
                        :class="['flex', sidebarCollapsed ? 'lg:justify-center lg:px-0' : '']"
                    >
                        <FolderPlusIcon class="size-4 shrink-0" />
                        <span :class="{ 'lg:hidden': sidebarCollapsed }">New folder</span>
                    </button>
                </nav>

                <div
                    class="min-h-0 flex-1 flex-col lg:w-96 lg:flex-none lg:border-r"
                    :class="thread || loadingThread ? 'hidden lg:flex' : 'flex'"
                >
                    <div v-if="selecting" class="flex items-center gap-1 border-b p-3">
                        <input type="checkbox" class="mr-1 size-4 shrink-0 cursor-pointer accent-primary" :checked="allSelected" aria-label="Select all" @change="toggleAll" />
                        <span class="mr-auto min-w-0 truncate text-sm font-medium">{{ selected.size }} selected</span>
                        <Button variant="ghost" size="icon-sm" title="Mark as read" @click="bulkSelected('read')"><MailOpenIcon class="size-4" /></Button>
                        <Button variant="ghost" size="icon-sm" title="Mark as unread" @click="bulkSelected('unread')"><MailIcon class="size-4" /></Button>
                        <Button variant="ghost" size="icon-sm" title="Star" @click="bulkSelected('flag')"><StarIcon class="size-4" /></Button>
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button variant="ghost" size="icon-sm" title="Move to"><FolderInputIcon class="size-4" /></Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem v-for="f in folders.filter((f) => ! f.virtual && f.name !== currentFolder)" :key="f.name" @select="bulkSelected('move', { to: f.name })">
                                    <component :is="folderIcon(f.name)" class="size-4" />
                                    {{ f.label }}
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                        <Button v-if="currentFolder !== 'Junk'" variant="ghost" size="icon-sm" title="This is spam" @click="bulkSelected('spam')"><ShieldAlertIcon class="size-4" /></Button>
                        <Button v-else variant="ghost" size="icon-sm" title="Not spam" @click="bulkSelected('notspam')"><ShieldCheckIcon class="size-4" /></Button>
                        <Button variant="ghost" size="icon-sm" title="Delete" @click="bulkSelected('delete')"><Trash2Icon class="size-4 text-destructive" /></Button>
                        <Button variant="ghost" size="icon-sm" title="Clear selection" @click="selected = new Set()"><XIcon class="size-4" /></Button>
                    </div>
                    <div v-else class="flex items-center gap-2 border-b p-3">
                        <Button variant="ghost" size="icon-sm" class="shrink-0 lg:hidden" aria-label="Folders" @click="mobileFoldersOpen = true">
                            <MenuIcon class="size-4" />
                        </Button>
                        <div class="relative flex-1">
                            <SearchIcon class="pointer-events-none absolute left-3 top-1/2 size-3.5 -translate-y-1/2 text-muted-foreground" />
                            <Input v-model="search" placeholder="Search mail" class="h-9 rounded-full bg-muted/50 pl-9 text-sm border-transparent" />
                        </div>
                        <Select v-model="sortOrder">
                            <SelectTrigger class="w-24 rounded-full text-xs" aria-label="Sort order">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="newest">Newest</SelectItem>
                                <SelectItem value="oldest">Oldest</SelectItem>
                            </SelectContent>
                        </Select>
                        <Button
                            v-if="currentFolder === 'Trash' || currentFolder === 'Junk'"
                            variant="ghost"
                            size="icon-sm"
                            title="Empty folder"
                            @click="confirmingEmpty = true"
                        >
                            <EraserIcon class="size-4 text-destructive" />
                        </Button>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto" :class="{ 'opacity-50': loadingMessages }">
                        <TransitionGroup
                            tag="div"
                            class="relative divide-y"
                            enter-active-class="transition duration-200"
                            enter-from-class="-translate-y-1 opacity-0"
                            leave-active-class="absolute inset-x-0 transition duration-200"
                            leave-to-class="translate-x-6 opacity-0"
                            move-class="transition duration-200"
                        >
                        <div v-for="t in threads" :key="t.key">
                        <div class="relative overflow-hidden">
                        <div
                            v-if="swipeLookOf(t)"
                            class="absolute inset-y-0 flex items-center overflow-hidden px-6 text-white transition-opacity lg:hidden"
                            :class="[swipeLookOf(t).bg, swipe.dir === 'right' ? 'left-0 justify-start' : 'right-0 justify-end', swipeArmed(t) ? 'opacity-100' : 'opacity-50']"
                            :style="{ width: `${Math.abs(swipeOffset(t))}px`, transition: `width ${swipeTransition(t)}, opacity 150ms` }"
                        >
                            <component :is="swipeLookOf(t).icon" class="size-5 transition-transform" :class="swipeArmed(t) ? 'scale-125' : ''" />
                        </div>
                        <div
                            :draggable="dragEnabled && canDrag(t.latest)"
                            @dragstart="onDragStart($event, t.latest)"
                            @dragend="onDragEnd"
                            @click="onRowClick(t)"
                            @touchstart.passive="onSwipeStart($event, t)"
                            @touchmove.passive="onSwipeMove($event, t)"
                            @touchend="onSwipeEnd(t)"
                            @touchcancel="onSwipeEnd(t)"
                            :style="{ transform: swipeOffset(t) ? `translateX(${swipeOffset(t)}px)` : undefined, transition: `transform ${swipeTransition(t)}`, touchAction: 'pan-y' }"
                            class="group relative flex items-start gap-3 bg-background px-4 py-3 max-lg:select-none lg:bg-card text-left lg:hover:bg-accent"
                            :class="[
                                canDrag(t.latest) ? 'cursor-grab active:cursor-grabbing' : 'cursor-pointer',
                                isDragging(t.latest) ? 'opacity-40' : '',
                                thread?.some((m) => m.uid === t.latest.uid && m.folder === t.latest.folder) ? 'bg-accent' : '',
                            ]"
                        >
                            <input
                                type="checkbox"
                                draggable="false"
                                class="mt-2.5 size-4 shrink-0 cursor-pointer accent-primary"
                                :class="selecting ? '' : 'lg:opacity-0 lg:group-hover:opacity-100 lg:focus-visible:opacity-100'"
                                :checked="selected.has(t.key)"
                                :aria-label="`Select ${t.latest.subject}`"
                                @click.stop
                                @change="toggleSelect(t)"
                            />
                            <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold text-white" :class="avatarColor(counterpart(t.latest))">
                                {{ initials(counterpart(t.latest)) }}
                            </span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-sm" :class="t.unread ? 'font-semibold' : 'text-muted-foreground'">
                                        {{ counterpartName(t.latest) }}
                                        <span v-if="counterpart(t.latest)" class="font-normal text-muted-foreground">&lt;{{ extractEmail(counterpart(t.latest)) }}&gt;</span>
                                    </p>
                                    <span class="shrink-0 text-xs text-muted-foreground">{{ itemDate(t.latest) }}<template v-if="agoLabel(t.latest)"> · {{ agoLabel(t.latest) }}</template></span>
                                    <StarIcon v-if="t.latest.flagged" class="size-3.5 shrink-0 fill-amber-400 text-amber-400 lg:group-hover:hidden" />
                                </div>
                                <p class="flex items-center gap-1.5 truncate text-sm" :class="t.unread ? 'font-medium text-foreground' : 'text-muted-foreground'">
                                    <span v-if="t.unread" class="size-1.5 shrink-0 rounded-full bg-primary" />
                                    {{ t.latest.subject }}
                                    <button
                                        v-if="t.count > 1"
                                        type="button"
                                        draggable="false"
                                        class="inline-flex shrink-0 items-center gap-0.5 rounded-full bg-secondary px-1.5 py-0.5 text-[10px] font-medium text-secondary-foreground transition hover:bg-accent-foreground/20"
                                        :title="expanded.has(t.key) ? 'Hide the messages' : `Show ${t.count} messages`"
                                        :aria-expanded="expanded.has(t.key)"
                                        @click.stop="toggleExpand(t.key)"
                                    >
                                        {{ t.count }}
                                        <ChevronRightIcon class="size-3 transition-transform" :class="expanded.has(t.key) ? 'rotate-90' : ''" />
                                    </button>
                                    <Badge v-if="t.latest.status" :variant="t.latest.status === 'failed' ? 'destructive' : 'secondary'" class="shrink-0 rounded-full px-1.5 text-[10px] capitalize">
                                        {{ t.latest.status === 'pending' ? 'scheduled' : t.latest.status }}
                                    </Badge>
                                </p>
                                <p v-if="! OUTGOING.includes(t.latest.folder)" class="truncate text-xs text-muted-foreground">To: {{ recipientLabel(t.latest.to) }}</p>
                                <div class="-mr-2 mt-0.5 flex items-center justify-end lg:absolute lg:right-2 lg:top-1.5 lg:m-0 lg:hidden lg:rounded-md lg:border lg:bg-popover lg:shadow-md lg:group-hover:flex">
                                <Button
                                    v-if="t.latest.folder === 'Trash'"
                                    variant="ghost"
                                    size="icon-sm"
                                    draggable="false"
                                    class="shrink-0 hover:bg-accent"
                                    title="Restore to Inbox"
                                    @click.stop="restore(t.items.map(asItem))"
                                >
                                    <ArchiveRestoreIcon class="size-4 text-sky-500" />
                                </Button>
                                <Button
                                    v-if="t.latest.seen && ! OUTGOING.includes(t.latest.folder)"
                                    variant="ghost"
                                    size="icon-sm"
                                    draggable="false"
                                    class="shrink-0 hover:bg-accent"
                                    title="Mark as unread"
                                    @click.stop="markUnread(t.latest.uid, t.latest.folder)"
                                >
                                    <MailIcon class="size-4 text-muted-foreground" />
                                </Button>
                                <Button
                                    v-if="canDrag(t.latest)"
                                    variant="ghost"
                                    size="icon-sm"
                                    draggable="false"
                                    class="shrink-0 hover:bg-accent"
                                    :title="t.latest.flagged ? 'Remove star' : 'Star'"
                                    @click.stop="toggleStar(t.latest)"
                                >
                                    <StarIcon class="size-4" :class="t.latest.flagged ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground'" />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon-sm"
                                    draggable="false"
                                    class="shrink-0 hover:bg-accent"
                                    title="Delete"
                                    @click.stop="deleteTarget = { uid: t.latest.uid, subject: t.latest.subject, folder: t.latest.folder ?? currentFolder }"
                                >
                                    <Trash2Icon class="size-4 text-destructive" />
                                </Button>
                                                        </div>
                            </div>
                        </div>
                        </div>
                        <div v-if="t.count > 1 && expanded.has(t.key)" class="border-t bg-muted/20">
                            <div
                                v-for="m in t.items"
                                :key="messageKey(m)"
                                class="flex cursor-pointer items-center gap-2 py-2 pl-16 pr-4 text-sm transition hover:bg-accent"
                                @click="openThread(m, { focus: true })"
                            >
                                <span class="size-1.5 shrink-0 rounded-full" :class="m.seen ? '' : 'bg-primary'" />
                                <span class="min-w-0 flex-1 truncate" :class="m.seen ? 'text-muted-foreground' : 'font-medium'">{{ counterpartName(m) }}</span>
                                <Badge v-if="OUTGOING.includes(m.folder)" variant="secondary" class="shrink-0 rounded-full px-1.5 text-[10px]">{{ m.folder === 'Drafts' ? 'Draft' : 'Sent' }}</Badge>
                                <span class="shrink-0 text-xs text-muted-foreground">{{ itemDate(m) }}<template v-if="agoLabel(m)"> · {{ agoLabel(m) }}</template></span>
                            </div>
                        </div>
                        </div>
                        </TransitionGroup>
                        <div v-if="! loadingMessages && threads.length === 0" class="flex flex-col items-center gap-2 px-4 py-16 text-center text-sm text-muted-foreground">
                            <MailIcon class="size-8 text-muted-foreground/40" />
                            No messages in this folder.
                        </div>
                    </div>
                </div>

                <div class="min-h-0 min-w-0 flex-1 flex-col" :class="thread || loadingThread ? 'flex' : 'hidden lg:flex'">
                    <p v-if="loadingThread" class="p-6 text-sm text-muted-foreground">Loading...</p>
                    <template v-else-if="thread">
                        <div class="flex shrink-0 flex-wrap items-start gap-2 border-b p-3 sm:flex-nowrap sm:justify-between sm:gap-4 sm:p-4">
                            <Button variant="ghost" size="icon-sm" class="shrink-0 lg:hidden" aria-label="Back to list" @click="thread = null">
                                <ArrowLeftIcon class="size-4" />
                            </Button>
                            <h3 class="min-w-0 flex-1 break-words text-base font-semibold leading-snug sm:text-lg">{{ thread.at(-1).subject }}</h3>
                            <Button
                                v-if="thread.at(-1).folder === SCHEDULED"
                                variant="outline"
                                size="sm"
                                class="shrink-0 gap-2 rounded-full"
                                @click="deleteTarget = { uid: thread.at(-1).uid, subject: thread.at(-1).subject, folder: SCHEDULED }"
                            >
                                <XCircleIcon class="size-4" />
                                Cancel sending
                            </Button>
                            <div v-else class="flex shrink-0 items-center gap-2">
                                <Button
                                    v-if="thread.length > 1"
                                    variant="ghost"
                                    size="icon-sm"
                                    :title="allOpen ? 'Collapse earlier messages' : 'Expand all messages'"
                                    :aria-label="allOpen ? 'Collapse earlier messages' : 'Expand all messages'"
                                    @click="toggleAllMessages"
                                >
                                    <component :is="allOpen ? ChevronsDownUpIcon : ChevronsUpDownIcon" class="size-4" />
                                </Button>
                                <div class="hidden items-center gap-2 sm:flex">
                                    <ReuseThreadActions />
                                </div>
                            </div>
                        </div>

                        <div class="min-h-0 min-w-0 flex-1 space-y-3 overflow-y-auto overflow-x-hidden pb-20 sm:p-4">
                            <div v-for="m in thread" :id="`message-${messageKey(m)}`" :key="messageKey(m)" class="overflow-hidden border-y sm:rounded-xl sm:border">
                                <div
                                    class="flex items-start justify-between gap-2 px-3 py-2.5"
                                    :class="openKeys.has(messageKey(m)) ? 'bg-muted/30' : 'cursor-pointer hover:bg-accent/40'"
                                    @click="toggleMessage(m)"
                                >
                                    <div class="flex min-w-0 flex-1 items-start gap-3 text-left">
                                        <span class="flex size-7 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold text-white" :class="avatarColor(m.from)">
                                            {{ initials(m.from) }}
                                        </span>
                                        <div class="min-w-0 flex-1 text-sm">
                                            <p class="flex items-baseline gap-x-2">
                                                <span class="truncate"><span class="font-medium">{{ senderName(m.from) }}</span>
                                                <span v-if="openKeys.has(messageKey(m))" class="ml-1 text-xs text-muted-foreground">&lt;{{ extractEmail(m.from) }}&gt;</span></span>
                                                <span class="ml-auto shrink-0 whitespace-nowrap text-xs text-muted-foreground">{{ itemDate(m) }}<template v-if="agoLabel(m)"> · {{ agoLabel(m) }}</template></span>
                                            </p>
                                            <p v-if="openKeys.has(messageKey(m))" class="truncate text-xs text-muted-foreground">To: {{ recipientLabel(m.to) }}</p>
                                            <p v-else class="truncate text-xs text-muted-foreground">{{ snippet(m) || '(no text)' }}</p>
                                            <p v-if="m.status" class="text-xs" :class="m.status === 'failed' ? 'text-destructive' : 'text-muted-foreground'">
                                                {{ m.status === 'failed' ? `Failed: ${m.error ?? 'unknown error'}` : 'Waiting to be sent' }}
                                            </p>
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1">
                                        <PaperclipIcon v-if="! openKeys.has(messageKey(m)) && m.attachments?.length" class="size-3.5 text-muted-foreground" />
                                        <Button v-if="canDrag(m)" variant="ghost" size="icon-sm" class="hover:bg-background" :title="m.flagged ? 'Remove star' : 'Star'" @click.stop="toggleStar(m)">
                                            <StarIcon class="size-4" :class="m.flagged ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground'" />
                                        </Button>
                                        <Button v-if="openKeys.has(messageKey(m)) && ! OUTGOING.includes(m.folder)" variant="ghost" size="icon-sm" class="hover:bg-background" title="Mark as unread" @click.stop="markUnread(m.uid, m.folder)">
                                            <MailIcon class="size-4" />
                                        </Button>
                                        <Button
                                            v-if="m.folder !== SCHEDULED"
                                            variant="ghost"
                                            size="icon-sm"
                                            class="hover:bg-background"
                                            title="Delete"
                                            @click.stop="deleteTarget = { uid: m.uid, subject: m.subject, folder: m.folder ?? currentFolder }"
                                        >
                                            <Trash2Icon class="size-4 text-destructive" />
                                        </Button>
                                    </div>
                                </div>
                                <template v-if="openKeys.has(messageKey(m))">
                                    <EmailBody :html="m.body" />
                                    <div v-if="m.attachments?.length" class="flex flex-wrap gap-2 border-t bg-muted/30 p-3">
                                        <a
                                            v-for="a in m.attachments"
                                            :key="a.id"
                                            :href="WebmailController.downloadAttachment.url({ uid: m.uid, attachmentId: encodeURIComponent(a.id) }, { query: { folder: m.folder } })"
                                            target="_blank"
                                            class="flex items-center gap-1.5 rounded-full border bg-background px-3 py-1.5 text-xs transition hover:bg-accent"
                                        >
                                            <PaperclipIcon class="size-3.5 text-muted-foreground" />
                                            {{ a.name }}
                                            <span class="text-muted-foreground">({{ formatSize(a.size) }})</span>
                                        </a>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div v-if="thread.at(-1).folder !== SCHEDULED" class="fixed inset-x-0 bottom-[calc(3.6rem+env(safe-area-inset-bottom))] z-30 flex items-center justify-center gap-2 border-t bg-background px-2 pb-4 pt-2 sm:hidden">
                            <ReuseThreadActions />
                        </div>
                    </template>
                    <div v-else class="flex h-full flex-col items-center justify-center gap-2 p-16 text-center text-sm text-muted-foreground">
                        <MailIcon class="size-8 text-muted-foreground/40" />
                        Select a conversation to read it.
                    </div>
                </div>
            </div>
        </div>

        <Dialog v-model:open="creatingFolder">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>New folder</DialogTitle>
                </DialogHeader>
                <form @submit.prevent="createFolder" class="space-y-4">
                    <div class="space-y-1.5">
                        <Label for="folder-name">Name</Label>
                        <Input id="folder-name" v-model="newFolderName" type="text" placeholder="Archive" autofocus required />
                    </div>
                    <DialogFooter>
                        <Button type="submit" :disabled="savingFolder">{{ savingFolder ? 'Creating...' : 'Create' }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <AlertDialog :open="deleteTarget !== null" @update:open="(v) => !v && (deleteTarget = null)">
            <AlertDialogContent v-if="deleteTarget">
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {{ deleteTarget.folder === SCHEDULED ? 'Cancel this scheduled message?'
                            : deleteTarget.folder === 'Trash' || deleteTarget.folder === 'Junk' ? 'Permanently delete this message?' : 'Move this message to Trash?' }}
                    </AlertDialogTitle>
                    <AlertDialogDescription>"{{ deleteTarget.subject }}"</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <Button variant="destructive" :disabled="deleting" @click="confirmDeleteMessage">
                        {{ deleteTarget.folder === SCHEDULED ? 'Cancel sending' : 'Delete' }}
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog :open="deleteFolderTarget !== null" @update:open="(v) => !v && (deleteFolderTarget = null)">
            <AlertDialogContent v-if="deleteFolderTarget">
                <AlertDialogHeader>
                    <AlertDialogTitle>Delete folder {{ deleteFolderTarget.label }}?</AlertDialogTitle>
                    <AlertDialogDescription>All messages inside it will be permanently deleted. This cannot be undone.</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <Button variant="destructive" :disabled="deletingFolder" @click="confirmDeleteFolder">Delete</Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>

        <AlertDialog v-model:open="confirmingEmpty">
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle>Empty this folder?</AlertDialogTitle>
                    <AlertDialogDescription>All messages in it will be permanently deleted. This cannot be undone.</AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Cancel</AlertDialogCancel>
                    <Button variant="destructive" :disabled="emptyingFolder" @click="emptyCurrentFolder">Empty</Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
        <!-- While dragging a message: a hint, shown on screens where drag and drop is available -->
        <Transition
            enter-active-class="transition duration-200"
            enter-from-class="translate-y-2 opacity-0"
            leave-active-class="transition duration-150"
            leave-to-class="translate-y-2 opacity-0"
        >
            <div
                v-if="dragItem"
                class="pointer-events-none fixed bottom-6 left-1/2 z-50 hidden max-w-[28rem] -translate-x-1/2 items-center gap-2 rounded-full border bg-card px-4 py-2 text-sm shadow-lg lg:flex"
            >
                <FolderIcon class="size-4 shrink-0 text-primary" />
                <span class="shrink-0">Drop on a folder to move</span>
                <span class="truncate text-muted-foreground">{{ dragItems.length > 1 ? `${dragItems.length} messages` : dragItem.subject }}</span>
            </div>
        </Transition>

        <ContactsDialog v-if="showContacts" v-model:open="showContacts" />
        <SettingsDialog v-if="showSettings" v-model:open="showSettings" :folders="folders" @signature="(html) => (signature = html)" @swipe="(value) => (swipeSettings = value)" />

        <ComposeDialog
            v-if="compose"
            :key="compose.key"
            :initial="compose"
            :can-schedule="canSchedule"
            :signature="signature"
            @close="closeCompose"
            @sent="loadMessages"
            @queue="queueSend"
            @draft="compose.draftSaved = true"
        />
    </AppLayout>
</template>
