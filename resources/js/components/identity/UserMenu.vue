<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Compass, History, LayoutGrid, LogOut } from '@lucide/vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { useInitials } from '@/composables/useInitials';
import { home, logout, plays } from '@/routes';
import { index as studioIndex } from '@/routes/studio';
import type { User } from '@/types';

// Avatar menu for signed-in users (PRD §7). Shows the public name and avatar only.
defineProps<{ user: User }>();

const { getInitials } = useInitials();
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger :as-child="true">
            <Button
                variant="ghost"
                size="icon"
                class="rounded-full"
                aria-label="Account menu"
            >
                <Avatar class="size-8 overflow-hidden rounded-full">
                    <AvatarImage
                        v-if="user.avatar_url"
                        :src="user.avatar_url"
                        :alt="user.name"
                        referrerpolicy="no-referrer"
                    />
                    <AvatarFallback>{{
                        getInitials(user.name)
                    }}</AvatarFallback>
                </Avatar>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-56">
            <DropdownMenuLabel class="p-0 font-normal">
                <div class="flex items-center gap-2 px-1 py-1.5 text-sm">
                    <UserInfo :user="user" />
                </div>
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <!-- Shortcuts (ux-improvements #4): on phones the sidebar is at the bottom. -->
            <DropdownMenuItem :as-child="true">
                <Link :href="home()" class="block w-full cursor-pointer">
                    <Compass class="mr-2 size-4" />
                    Explore
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem :as-child="true">
                <Link :href="plays()" class="block w-full cursor-pointer">
                    <History class="mr-2 size-4" />
                    My plays
                </Link>
            </DropdownMenuItem>
            <DropdownMenuItem :as-child="true">
                <Link :href="studioIndex()" class="block w-full cursor-pointer">
                    <LayoutGrid class="mr-2 size-4" />
                    Creator Studio
                </Link>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <DropdownMenuItem :as-child="true">
                <Link
                    :href="logout()"
                    as="button"
                    class="block w-full cursor-pointer"
                    data-test="logout-button"
                    @click="router.flushAll()"
                >
                    <LogOut class="mr-2 size-4" />
                    Log out
                </Link>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
