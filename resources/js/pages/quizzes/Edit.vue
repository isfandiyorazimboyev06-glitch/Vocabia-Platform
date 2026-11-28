<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import PublishDialog from '@/components/quizzes/PublishDialog.vue';
import QuizEditor from '@/components/quizzes/QuizEditor.vue';
import { Button } from '@/components/ui/button';
import { index as studioIndex } from '@/routes/studio';
import { destroy } from '@/routes/studio/quizzes';
import type { QuizDraft } from '@/types';

// Edit a draft (PRD §5, §7). Publishing uses the saved draft, so it's disabled while
// there are unsaved changes.
const props = defineProps<{ quiz: QuizDraft }>();

const editor = ref<{ isDirty: boolean } | null>(null);
const confirmingDelete = ref(false);

function deleteDraft(): void {
    router.delete(destroy(props.quiz.id).url);
}
</script>

<template>
    <Head :title="`Edit ${quiz.title}`" />
    <div class="mx-auto max-w-3xl">
        <Link
            :href="studioIndex()"
            class="text-sm text-muted-foreground hover:underline"
        >
            ← My quizzes
        </Link>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <Heading title="Edit draft" :description="quiz.title" />
            <div class="flex items-center gap-2">
                <span
                    v-if="editor?.isDirty"
                    class="text-sm text-muted-foreground"
                >
                    Save before publishing
                </span>
                <PublishDialog
                    :quiz-id="quiz.id"
                    :title="quiz.title"
                    :disabled="editor?.isDirty"
                />
                <Button
                    size="sm"
                    variant="ghost"
                    class="text-red-600 dark:text-red-500"
                    @click="confirmingDelete = true"
                >
                    Delete draft
                </Button>
            </div>
        </div>
        <ConfirmDialog
            v-model:open="confirmingDelete"
            :title="`Delete “${quiz.title}”?`"
            description="The draft, its questions and your test plays are deleted. This can’t be undone."
            confirm-label="Delete draft"
            destructive
            @confirm="deleteDraft"
        />
        <QuizEditor ref="editor" :quiz="quiz" />
    </div>
</template>
