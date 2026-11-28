<script setup lang="ts">
import type { QuizMode } from '@/types';

// The rules before Start (docs/features/ux-improvements.md #2), from PRD §6: sudden
// death, the per-question timer, focus loss, the two modes, the desktop keys.
defineProps<{ mode: QuizMode | null; seconds: number | null }>();
</script>

<template>
    <section
        class="mx-auto w-full max-w-md space-y-2 rounded-xl border bg-muted/30 p-4 text-sm"
        data-test="how-to-play"
    >
        <p class="font-medium">How to play</p>
        <ul class="list-disc space-y-1 pl-5 text-muted-foreground">
            <li v-if="seconds">
                You have {{ seconds }} seconds for each question.
            </li>
            <li>One wrong answer or running out of time ends the run.</li>
            <li>
                Stay on this tab: switching away while a question is showing
                ends the run.
            </li>
            <li v-if="mode === 'strict'">
                Strict: questions come one at a time, and every answer is
                checked on the server.
            </li>
            <li v-else-if="mode === 'casual'">
                Casual: all questions load at once and answers are checked
                instantly in your browser.
            </li>
            <li class="hidden pointer-fine:list-item">
                Answer with the W, A, S and D keys.
            </li>
        </ul>
    </section>
</template>
