<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import SignInWithGoogleButton from '@/components/identity/SignInWithGoogleButton.vue';
import UserMenu from '@/components/identity/UserMenu.vue';
import AppearanceToggle from '@/components/layout/AppearanceToggle.vue';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';
import { index as studioIndex } from '@/routes/studio';

// PRD §7 top bar. Left: logo (search arrives with Explore, M5).
// Right: appearance toggle (Q9), Creator Studio (signed-in), then the avatar menu or
// "Sign in with Google".
const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <header class="sticky top-0 z-30 border-b bg-background/95 backdrop-blur">
        <div class="mx-auto flex h-14 items-center gap-4 px-4">
            <Link :href="home()" class="flex items-center">
                <AppLogo />
            </Link>

            <div class="ml-auto flex items-center gap-2">
                <AppearanceToggle />
                <Button v-if="user" :as-child="true" variant="ghost" size="sm">
                    <Link :href="studioIndex()">Creator Studio</Link>
                </Button>
                <UserMenu v-if="user" :user="user" />
                <SignInWithGoogleButton v-else />
            </div>
        </div>
    </header>
</template>
