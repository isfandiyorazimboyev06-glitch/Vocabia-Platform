<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import QuizEditor from '@/components/quizzes/QuizEditor.vue';
import { index as studioIndex } from '@/routes/studio';
</script>

<template>
    <Head title="New quiz" />
    <div class="mx-auto max-w-3xl">
        <Link
            :href="studioIndex()"
            class="text-sm text-muted-foreground hover:underline"
        >
            ← My quizzes
        </Link>
        <Heading title="New quiz" class="mt-2" />
        <QuizEditor />
    </div>
</template>
