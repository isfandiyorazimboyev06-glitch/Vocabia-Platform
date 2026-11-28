<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

// PRD §5 unpublishing effects: the quiz page shows this to everyone except the creator.
// No quiz details are sent.
</script>

<template>
    <Head title="Quiz unavailable" />
    <div class="mx-auto max-w-xl space-y-4 py-16 text-center">
        <p class="text-xl font-semibold" data-test="unavailable">
            This quiz is no longer available.
        </p>
        <Button :as-child="true" variant="outline">
            <Link :href="home()">Back to Explore</Link>
        </Button>
    </div>
</template>
