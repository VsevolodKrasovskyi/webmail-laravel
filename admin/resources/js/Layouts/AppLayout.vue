<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import DashboardController from '@/actions/App/Http/Controllers/DashboardController';
import DomainController from '@/actions/App/Http/Controllers/DomainController';
import MailboxController from '@/actions/App/Http/Controllers/MailboxController';
import AliasController from '@/actions/App/Http/Controllers/AliasController';
import ApiKeyController from '@/actions/App/Http/Controllers/ApiKeyController';
import ApiTokenController from '@/actions/App/Http/Controllers/ApiTokenController';
import UserController from '@/actions/App/Http/Controllers/UserController';
import WebmailController from '@/actions/App/Http/Controllers/WebmailController';
import { Link, usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import {
    LayoutDashboardIcon,
    GlobeIcon,
    MailIcon,
    ArrowRightLeftIcon,
    UsersIcon,
    KeyRoundIcon,
    TerminalIcon,
    MenuIcon,
    ChevronLeftIcon,
    ChevronRightIcon,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import AppSidebar from '@/components/AppSidebar.vue';
import Sonner from '@/components/ui/sonner/Sonner.vue';

const page = usePage();

// Domains and Aliases are for those who manage a domain, the Administration group for administrators.
const groups = computed(() => {
    const user = page.props.auth.user;

    const main = [
        { href: DashboardController.url(), label: 'Dashboard', icon: LayoutDashboardIcon },
        ...(user?.manages_domains ? [{ href: DomainController.index.url(), label: 'Domains', icon: GlobeIcon }] : []),
        // Webmail is opened from the Mailboxes list, so it keeps this item highlighted.
        { href: MailboxController.index.url(), also: [WebmailController.index.url()], label: 'Mailboxes', icon: MailIcon },
        ...(user?.manages_domains ? [{ href: AliasController.index.url(), label: 'Aliases', icon: ArrowRightLeftIcon }] : []),
    ];

    const admin = user?.is_admin ? [
        { href: UserController.index.url(), label: 'Users', icon: UsersIcon },
        { href: ApiKeyController.index.url(), label: 'API keys', icon: KeyRoundIcon },
        { href: ApiTokenController.index.url(), label: 'API access', icon: TerminalIcon },
    ] : [];

    return [
        { label: null, items: main },
        ...(admin.length ? [{ label: 'Administration', items: admin }] : []),
    ].map((group) => ({ ...group, items: group.items.map((item) => ({ ...item, active: isActive(item) })) }));
});

// Phones: the sidebar is a drawer opened from the top bar. It closes after a navigation, on Escape and on a wide screen.
const menuOpen = ref(false);

// Desktop: the sidebar can shrink to icons. The choice is remembered in this browser.
const STORAGE_KEY = 'sidebar-collapsed';

function readCollapsed() {
    try {
        return localStorage.getItem(STORAGE_KEY) === '1';
    } catch {
        return false;
    }
}

const collapsed = ref(readCollapsed());

function toggleCollapsed() {
    collapsed.value = ! collapsed.value;
    try {
        localStorage.setItem(STORAGE_KEY, collapsed.value ? '1' : '0');
    } catch {
        // Private mode or blocked storage: it just is not remembered.
    }
}

function onKey(event) {
    if (event.key === 'Escape') menuOpen.value = false;
}

function onResize() {
    if (window.innerWidth >= 1024) menuOpen.value = false;
}

onMounted(() => {
    window.addEventListener('keydown', onKey);
    window.addEventListener('resize', onResize);
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    window.removeEventListener('resize', onResize);
    document.body.style.overflow = '';
});

watch(menuOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
});

watch(() => page.url, () => (menuOpen.value = false));

watch(
    () => page.props.flash?.success,
    (message) => {
        if (message) {
            toast.success(message);
        }
    },
);

watch(
    () => page.props.flash?.error,
    (message) => {
        if (message) {
            toast.error(message);
        }
    },
);

function isActive(item) {
    return [item.href, ...(item.also ?? [])].some((href) => (
        page.url === href || page.url.startsWith(`${href}/`) || page.url.startsWith(`${href}?`)
    ));
}

</script>

<template>
    <div class="min-h-screen bg-background text-foreground">
        <!-- Plain (uncolored) toasts in the bottom right. -->
        <Sonner position="bottom-right" />

        <!-- Phones and tablets: top bar with the menu button -->
        <header class="sticky top-0 z-40 flex h-14 items-center gap-2 border-b bg-background/95 px-2 backdrop-blur supports-backdrop-filter:bg-background/60 lg:hidden">
            <Button variant="ghost" size="icon" aria-label="Open menu" @click="menuOpen = true">
                <MenuIcon class="size-5" />
            </Button>
            <Link :href="DashboardController.url()" class="flex items-center gap-2.5">
                <span class="flex size-7 items-center justify-center rounded-lg bg-blue-600 text-white">
                    <MailIcon class="size-4" />
                </span>
                <span class="text-base font-semibold">Mail Admin</span>
            </Link>
        </header>

        <Transition
            enter-active-class="transition-opacity duration-300 ease-out"
            leave-active-class="transition-opacity duration-300 ease-in"
            enter-from-class="opacity-0"
            leave-to-class="opacity-0"
        >
            <div v-if="menuOpen" class="fixed inset-0 z-50 bg-black/50 lg:hidden" @click="menuOpen = false" />
        </Transition>

        <!-- One sidebar: a fixed column from lg up, a slide-in drawer below -->
        <aside
            class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] border-r bg-background transition-[transform,translate,visibility,width] duration-300 ease-out lg:z-30 lg:duration-200 lg:max-w-none lg:translate-x-0"
            :class="[
                menuOpen ? 'translate-x-0' : '-translate-x-full max-lg:invisible',
                collapsed ? 'lg:w-16' : 'lg:w-56',
            ]"
        >
            <AppSidebar :groups="groups" :collapsed="collapsed" />

            <!-- Desktop only: a round handle on the edge of the sidebar -->
            <button
                type="button"
                class="absolute -right-3.5 top-1/2 z-10 hidden size-7 -translate-y-1/2 items-center justify-center rounded-full border bg-background text-muted-foreground shadow-sm transition-colors hover:bg-accent hover:text-foreground lg:flex"
                :title="collapsed ? 'Expand menu' : 'Collapse menu'"
                :aria-label="collapsed ? 'Expand menu' : 'Collapse menu'"
                @click="toggleCollapsed"
            >
                <component :is="collapsed ? ChevronRightIcon : ChevronLeftIcon" class="size-4" />
            </button>
        </aside>

        <main
            class="px-3 py-4 pb-6 transition-[padding] duration-200 motion-reduce:transition-none sm:px-6 sm:py-8 lg:pr-8"
            :class="collapsed ? 'lg:pl-[calc(4rem+2rem)]' : 'lg:pl-[calc(14rem+2rem)]'"
        >
            <slot />
        </main>
    </div>
</template>
