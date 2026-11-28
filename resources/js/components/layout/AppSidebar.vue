<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import GuestSignInCard from '@/components/identity/GuestSignInCard.vue';

// PRD §7 left sidebar. Guests: the sign-in card. Signed-in users: the 5 most recently
// attempted quizzes and "Show all" (Progress, M4).
const page = usePage();
const user = computed(() => page.props.auth.user);
</script>

<template>
    <aside class="w-full shrink-0 p-4 md:w-64 md:border-r">
        <GuestSignInCard v-if="!user" />
    </aside>
</template>
