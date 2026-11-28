<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

// Friendly error pages inside the site layout (docs/features/ux-improvements.md #1).
const props = defineProps<{ status: number }>();

const messages: Record<number, { title: string; text: string }> = {
    403: {
        title: 'You can’t open this page',
        text: 'It belongs to someone else, or you need to sign in with a different account.',
    },
    404: {
        title: 'Page not found',
        text: 'This page doesn’t exist, or the quiz isn’t available any more.',
    },
    429: {
        title: 'Slow down a little',
        text: 'Too many requests in a short time. Please wait a minute and try again.',
    },
    500: {
        title: 'Something went wrong',
        text: 'An error on our side stopped this page. Please try again in a moment.',
    },
    503: {
        title: 'Back soon',
        text: 'Vocabia is being updated. Please try again in a few minutes.',
    },
};

const message = computed(() => messages[props.status] ?? messages[500]);
</script>

<template>
    <Head :title="message.title" />
    <div
        class="mx-auto flex max-w-md flex-col items-center gap-3 py-16 text-center"
        data-test="error-page"
    >
        <p class="text-5xl font-bold text-muted-foreground tabular-nums">
            {{ status }}
        </p>
        <h1 class="text-xl font-semibold">{{ message.title }}</h1>
        <p class="text-muted-foreground">{{ message.text }}</p>
        <Button :as-child="true" class="mt-2">
            <Link :href="home()">Back to Explore</Link>
        </Button>
    </div>
</template>
