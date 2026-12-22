<script setup>
import { Link, usePage, router } from '@inertiajs/vue3';
import DashboardController from '@/actions/App/Http/Controllers/DashboardController';
import SettingsController from '@/actions/App/Http/Controllers/SettingsController';
import AuthenticatedSessionController from '@/actions/App/Http/Controllers/Auth/AuthenticatedSessionController';
import { MailIcon, SettingsIcon, LogOutIcon, ChevronsUpDownIcon } from '@lucide/vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu, DropdownMenuTrigger, DropdownMenuContent, DropdownMenuLabel,
    DropdownMenuSeparator, DropdownMenuItem,
} from '@/components/ui/dropdown-menu';

// Content of the sidebar, shared by the fixed desktop column and the phone drawer.
// groups: [{ label, items: [{ href, label, icon, active }] }]
// collapsed: icons only. Applies from lg up (the fixed column), the phone drawer is always open wide.
defineProps({
    groups: Array,
    collapsed: Boolean,
});

const page = usePage();

function logout() {
    router.post(AuthenticatedSessionController.destroy());
}

const initials = (email) => (email ? email.slice(0, 2).toUpperCase() : '?');
</script>

<template>
    <div class="flex h-full flex-col overflow-hidden">
        <Link :href="DashboardController.url()" class="flex h-14 shrink-0 items-center gap-2.5 px-4" :title="collapsed ? 'Mail Admin' : undefined">
            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-blue-600 text-white">
                <MailIcon class="size-4.5" />
            </span>
            <span class="whitespace-nowrap text-base font-semibold transition-opacity duration-200 motion-reduce:transition-none" :class="collapsed && 'lg:opacity-0'">Mail Admin</span>
        </Link>

        <nav class="flex-1 space-y-5 overflow-y-auto overflow-x-hidden px-3 py-3" aria-label="Main">
            <div
                v-for="(group, i) in groups"
                :key="i"
                class="space-y-1 transition-[padding] duration-200 motion-reduce:transition-none"
                :class="collapsed && i > 0 && 'lg:border-t lg:pt-4'"
            >
                <p
                    v-if="group.label"
                    class="overflow-hidden whitespace-nowrap px-3 pb-1 text-xs font-medium uppercase tracking-wide text-muted-foreground transition-[opacity,height,padding] duration-200 motion-reduce:transition-none"
                    :class="collapsed && 'lg:h-0 lg:pb-0 lg:opacity-0'"
                >
                    {{ group.label }}
                </p>
                <Link
                    v-for="item in group.items"
                    :key="item.href"
                    :href="item.href"
                    :title="collapsed ? item.label : undefined"
                    class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium transition-colors lg:py-2"
                    :class="item.active ? 'bg-accent text-accent-foreground' : 'text-muted-foreground hover:bg-accent/60 hover:text-foreground'"
                    :aria-current="item.active ? 'page' : undefined"
                >
                    <component :is="item.icon" class="size-4.5 shrink-0" />
                    <span class="whitespace-nowrap transition-opacity duration-200 motion-reduce:transition-none" :class="collapsed && 'lg:opacity-0'">{{ item.label }}</span>
                </Link>
            </div>

        </nav>

        <div class="shrink-0 border-t p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <button
                        class="flex w-full items-center gap-3 rounded-lg p-2 text-left outline-none transition-[padding,background-color] duration-200 hover:bg-accent/60 focus-visible:ring-2 focus-visible:ring-ring motion-reduce:transition-none"
                        :class="collapsed && 'lg:p-0.5'"
                        :title="collapsed ? page.props.auth.user?.email : undefined"
                        aria-label="Account"
                    >
                        <Avatar class="size-9 shrink-0">
                            <AvatarImage v-if="page.props.auth.user?.avatar" :src="page.props.auth.user.avatar" referrer-policy="no-referrer" alt="" />
                            <AvatarFallback class="bg-primary text-xs text-primary-foreground">
                                {{ initials(page.props.auth.user?.email) }}
                            </AvatarFallback>
                        </Avatar>
                        <span class="min-w-0 flex-1 transition-opacity duration-200 motion-reduce:transition-none" :class="collapsed && 'lg:opacity-0'">
                            <span class="block truncate text-sm font-medium">{{ page.props.auth.user?.name }}</span>
                            <span class="block truncate text-xs text-muted-foreground">{{ page.props.auth.user?.email }}</span>
                        </span>
                        <ChevronsUpDownIcon class="size-4 shrink-0 text-muted-foreground transition-opacity duration-200 motion-reduce:transition-none" :class="collapsed && 'lg:opacity-0'" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent side="top" align="start" class="w-60">
                    <DropdownMenuItem class="gap-2 py-2.5" @click="router.visit(SettingsController.show.url())">
                        <SettingsIcon class="size-4" />
                        Settings
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem class="gap-2 py-2.5" @click="logout">
                        <LogOutIcon class="size-4" />
                        Log out
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </div>
</template>
