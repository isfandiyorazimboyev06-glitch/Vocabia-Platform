<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import PublishChecklist from '@/components/quizzes/PublishChecklist.vue';
import QuestionFields from '@/components/quizzes/QuestionFields.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { store, update } from '@/routes/studio/quizzes';
import type { QuestionDraft, QuizDraft, QuizMode } from '@/types';

// Draft editor (PRD §7): quiz fields plus question CRUD, saved together. Drafts may be
// incomplete; the server enforces length limits only (PRD §5).
const props = defineProps<{ quiz?: QuizDraft }>();

const MAX_QUESTIONS = 15; // owner decision M2 (publish allows 5–15)
const timers = [2, 3, 4, 5, 6, 7, 8, 9, 10]; // PRD §4: 2–10 s

type Fields = {
    title: string;
    description: string;
    mode: QuizMode | null;
    seconds_per_question: number | null;
    questions: QuestionDraft[];
};

function toFields(quiz?: QuizDraft): Fields {
    return {
        title: quiz?.title ?? '',
        description: quiz?.description ?? '',
        mode: quiz?.mode ?? null,
        seconds_per_question: quiz?.seconds_per_question ?? null,
        questions: (quiz?.questions ?? []).map((q) => ({
            ...q,
            options: [...q.options] as QuestionDraft['options'],
        })),
    };
}

const form = useForm<Fields>(toFields(props.quiz));
const errors = computed(() => form.errors as Record<string, string>);

function addQuestion(): void {
    form.questions.push({
        id: null,
        prompt: '',
        options: ['', '', '', ''],
        correct_option_index: null,
    });
}

function removeQuestion(index: number): void {
    form.questions.splice(index, 1);
}

function save(): void {
    if (props.quiz) {
        form.put(update(props.quiz.id).url, {
            preserveScroll: true,
            // New questions get their ids from the server: re-base the form on the
            // saved draft so the next save updates instead of re-creating them.
            onSuccess: (page) => {
                form.defaults(toFields(page.props.quiz as QuizDraft));
                form.reset();
            },
        });
    } else {
        form.post(store().url);
    }
}

defineExpose({ isDirty: computed(() => form.isDirty) });
</script>

<template>
    <form class="space-y-6" novalidate @submit.prevent="save">
        <div class="space-y-1.5">
            <Label for="title">Title</Label>
            <Input id="title" v-model="form.title" maxlength="80" required />
            <InputError :message="form.errors.title" />
        </div>

        <div class="space-y-1.5">
            <Label for="description">Description (optional)</Label>
            <textarea
                id="description"
                v-model="form.description"
                maxlength="500"
                rows="3"
                class="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
            />
            <InputError :message="form.errors.description" />
        </div>

        <div class="flex flex-wrap gap-8">
            <fieldset class="space-y-1.5">
                <legend class="text-sm font-medium">Mode</legend>
                <div class="flex gap-4">
                    <label
                        v-for="mode in ['strict', 'casual'] as const"
                        :key="mode"
                        class="flex items-center gap-2 text-sm capitalize"
                    >
                        <input
                            v-model="form.mode"
                            type="radio"
                            name="mode"
                            :value="mode"
                            class="size-4 accent-primary"
                        />
                        {{ mode }}
                    </label>
                </div>
                <InputError :message="form.errors.mode" />
            </fieldset>

            <div class="space-y-1.5">
                <Label for="timer">Seconds per question</Label>
                <select
                    id="timer"
                    v-model="form.seconds_per_question"
                    class="h-9 rounded-md border border-input bg-transparent px-3 text-sm shadow-xs dark:bg-input/30"
                >
                    <option :value="null">Not set</option>
                    <option v-for="s in timers" :key="s" :value="s">
                        {{ s }} s
                    </option>
                </select>
                <InputError :message="form.errors.seconds_per_question" />
            </div>
        </div>

        <section class="space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-semibold">
                    Questions ({{ form.questions.length }}/{{ MAX_QUESTIONS }})
                </h2>
            </div>
            <InputError :message="errors['questions']" />

            <QuestionFields
                v-for="(question, index) in form.questions"
                :key="question.id ?? `new-${index}`"
                v-model="form.questions[index]"
                :index="index"
                :errors="errors"
                @remove="removeQuestion(index)"
            />

            <Button
                type="button"
                variant="outline"
                :disabled="form.questions.length >= MAX_QUESTIONS"
                @click="addQuestion"
            >
                <Plus class="mr-1 size-4" />
                Add question
            </Button>
        </section>

        <PublishChecklist
            :mode="form.mode"
            :seconds="form.seconds_per_question"
            :questions="form.questions"
            :saved="quiz !== undefined"
        />

        <div class="flex items-center gap-3">
            <Button type="submit" :disabled="form.processing"
                >Save draft</Button
            >
            <span v-if="form.isDirty" class="text-sm text-muted-foreground">
                Unsaved changes
            </span>
        </div>
    </form>
</template>
