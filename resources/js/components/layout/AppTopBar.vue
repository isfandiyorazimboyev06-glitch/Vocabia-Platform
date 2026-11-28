<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import SearchBox from '@/components/discovery/SearchBox.vue';
import SignInWithGoogleButton from '@/components/identity/SignInWithGoogleButton.vue';
import UserMenu from '@/components/identity/UserMenu.vue';
import AppearanceToggle from '@/components/layout/AppearanceToggle.vue';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';
import { index as studioIndex } from '@/routes/studio';

// PRD §7 top bar. Left: logo and search (Discovery).
// Right: appearance toggle (Q9), Creator Studio (for guests too: PRD §3, clicking it
// prompts Google sign-in and returns to Studio, owner decision), then the avatar menu or
// "Sign in with Google".
const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <header class="sticky top-0 z-30 border-b bg-background/95 backdrop-blur">
        <div class="mx-auto flex h-14 items-center gap-4 px-4">
            <Link :href="home()" class="flex shrink-0 items-center">
                <AppLogo />
            </Link>
            <SearchBox class="hidden sm:block" />

            <div class="ml-auto flex items-center gap-2">
                <AppearanceToggle />
                <!-- From sm up; on phones it's in the avatar menu (signed in) and the
                     row must leave room for "Sign in with Google" (guests). -->
                <Button
                    :as-child="true"
                    variant="ghost"
                    size="sm"
                    class="hidden sm:inline-flex"
                >
                    <Link :href="studioIndex()">Creator Studio</Link>
                </Button>
                <UserMenu v-if="user" :user="user" />
                <SignInWithGoogleButton v-else />
            </div>
        </div>
        <!-- Phones: search gets its own full-width row (ux-improvements #3). -->
        <div class="px-4 pb-3 sm:hidden">
            <SearchBox full />
        </div>
    </header>
</template>
