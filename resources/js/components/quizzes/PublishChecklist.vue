<script setup lang="ts">
import { Check, Circle } from '@lucide/vue';
import { computed } from 'vue';
import type { QuestionDraft, QuizMode } from '@/types';

// Live guidance in the editor (docs/features/ux-improvements.md #5): the publish
// requirements of PRD §5, mirroring Quizzes' PublishQuiz::problems(). The server's
// check on publish stays the authority; this only shows what's still missing.
const props = defineProps<{
    mode: QuizMode | null;
    seconds: number | null;
    questions: QuestionDraft[];
    /** False on the New quiz page, which has no Publish button yet. */
    saved: boolean;
}>();

const MIN = 5;
const MAX = 15;

function problem(question: QuestionDraft): string | null {
    const options = question.options.map((option) => option.trim());

    if (question.prompt.trim() === '') {
        return 'enter a prompt';
    }

    if (options.some((option) => option === '')) {
        return 'fill in all 4 options';
    }

    if (new Set(options.map((option) => option.toLowerCase())).size !== 4) {
        return 'make the 4 options different';
    }

    if (question.correct_option_index === null) {
        return 'mark the correct option';
    }

    return null;
}

const incomplete = computed(() =>
    props.questions
        .map((question, index) => ({
            number: index + 1,
            problem: problem(question),
        }))
        .filter((item) => item.problem !== null),
);

const items = computed(() => [
    {
        done: props.questions.length >= MIN && props.questions.length <= MAX,
        label: `${MIN}–${MAX} questions (now ${props.questions.length})`,
    },
    { done: props.mode !== null, label: 'A mode: Strict or Casual' },
    {
        done:
            props.seconds !== null && props.seconds >= 2 && props.seconds <= 10,
        label: 'A timer (2–10 seconds per question)',
    },
    {
        done: props.questions.length > 0 && incomplete.value.length === 0,
        label: 'Every question has a prompt, 4 different options and a correct answer',
    },
]);

const ready = computed(() => items.value.every((item) => item.done));
</script>

<template>
    <section
        class="space-y-2 rounded-xl border bg-muted/30 p-4 text-sm"
        aria-label="Ready to publish?"
        data-test="publish-checklist"
    >
        <p class="font-medium">
            {{ ready ? 'Ready to publish ✓' : 'To publish, this quiz needs:' }}
        </p>
        <ul class="space-y-1">
            <li
                v-for="item in items"
                :key="item.label"
                class="flex items-start gap-2"
                :class="item.done ? 'text-muted-foreground' : ''"
            >
                <Check
                    v-if="item.done"
                    class="mt-0.5 size-4 shrink-0 text-green-600 dark:text-green-400"
                />
                <Circle
                    v-else
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                />
                <span>{{ item.label }}</span>
            </li>
        </ul>
        <ul
            v-if="incomplete.length"
            class="space-y-0.5 pl-6 text-xs text-muted-foreground"
        >
            <li v-for="item in incomplete" :key="item.number">
                Question {{ item.number }}: {{ item.problem }}
            </li>
        </ul>
        <p class="text-xs text-muted-foreground">
            <template v-if="saved">
                Save the draft, then publish it from here or from Creator
                Studio.
            </template>
            <template v-else>
                Save the draft first. Then you can publish it from its edit page
                or from Creator Studio.
            </template>
        </p>
    </section>
</template>
