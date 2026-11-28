<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import PublishDialog from '@/components/quizzes/PublishDialog.vue';
import StatusBadge from '@/components/quizzes/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { show } from '@/routes/quizzes';
import {
    create,
    destroy,
    duplicate,
    edit,
    stats,
    unpublish,
} from '@/routes/studio/quizzes';
import type { StudioQuiz } from '@/types';

// Creator Studio "My quizzes" (PRD §7): status, visibility and the allowed actions (§5).
// "Test play" (drafts) and "Open" open the quiz page, where the creator can play in any
// status (PRD §5, Q1). "Stats" (Analytics) for published and unpublished quizzes.
defineProps<{ quizzes: StudioQuiz[] }>();

function deleteDraft(quiz: StudioQuiz): void {
    if (
        window.confirm(
            `Delete the draft “${quiz.title}”? This can’t be undone.`,
        )
    ) {
        router.delete(destroy(quiz.id).url, { preserveScroll: true });
    }
}

function unpublishQuiz(quiz: StudioQuiz): void {
    if (
        window.confirm(
            `Unpublish “${quiz.title}”? Players won’t be able to start it.`,
        )
    ) {
        router.post(unpublish(quiz.id).url, {}, { preserveScroll: true });
    }
}

function duplicateQuiz(quiz: StudioQuiz): void {
    router.post(duplicate(quiz.id).url);
}
</script>

<template>
    <Head title="Creator Studio" />
    <div class="mx-auto max-w-4xl">
        <div class="flex items-start justify-between gap-4">
            <Heading title="Creator Studio" description="My quizzes" />
            <Button :as-child="true">
                <Link :href="create()">
                    <Plus class="mr-1 size-4" />
                    New quiz
                </Link>
            </Button>
        </div>

        <p v-if="quizzes.length === 0" class="text-muted-foreground">
            You haven’t created any quizzes yet.
        </p>

        <ul class="space-y-3">
            <li v-for="quiz in quizzes" :key="quiz.id" data-test="studio-quiz">
                <Card>
                    <CardContent
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div class="min-w-0 space-y-1">
                            <p class="truncate font-medium">{{ quiz.title }}</p>
                            <div
                                class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
                            >
                                <StatusBadge
                                    :status="quiz.status"
                                    :listed="quiz.is_listed"
                                />
                                <span
                                    >{{ quiz.question_count }}
                                    {{
                                        quiz.question_count === 1
                                            ? 'question'
                                            : 'questions'
                                    }}</span
                                >
                                <span v-if="quiz.mode" class="capitalize">{{
                                    quiz.mode
                                }}</span>
                            </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-if="quiz.can.edit"
                                :as-child="true"
                                size="sm"
                                variant="outline"
                            >
                                <Link :href="edit(quiz.id)">Edit</Link>
                            </Button>
                            <Button
                                :as-child="true"
                                size="sm"
                                variant="outline"
                            >
                                <Link
                                    :href="show(quiz.ulid)"
                                    data-test="open-quiz"
                                    >{{
                                        quiz.status === 'draft'
                                            ? 'Test play'
                                            : 'Open'
                                    }}</Link
                                >
                            </Button>
                            <PublishDialog
                                v-if="quiz.can.publish"
                                :quiz-id="quiz.id"
                                :title="quiz.title"
                                :label="
                                    quiz.status === 'unpublished'
                                        ? 'Publish again'
                                        : 'Publish'
                                "
                            />
                            <Button
                                v-if="quiz.can.unpublish"
                                size="sm"
                                variant="outline"
                                @click="unpublishQuiz(quiz)"
                            >
                                Unpublish
                            </Button>
                            <Button
                                v-if="quiz.status !== 'draft'"
                                :as-child="true"
                                size="sm"
                                variant="outline"
                            >
                                <Link :href="stats(quiz.id)" data-test="stats"
                                    >Stats</Link
                                >
                            </Button>
                            <Button
                                v-if="quiz.can.duplicate"
                                size="sm"
                                variant="outline"
                                @click="duplicateQuiz(quiz)"
                            >
                                Duplicate
                            </Button>
                            <Button
                                v-if="quiz.can.delete"
                                size="sm"
                                variant="ghost"
                                class="text-red-600 dark:text-red-500"
                                @click="deleteDraft(quiz)"
                            >
                                Delete
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </li>
        </ul>
    </div>
</template>
