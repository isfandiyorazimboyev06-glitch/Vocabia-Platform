<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Play, ThumbsUp } from '@lucide/vue';
import ModeBadge from '@/components/quizzes/ModeBadge.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/composables/useInitials';
import { show } from '@/routes/quizzes';
import type { QuizCardData } from '@/types';

// PRD §7 quiz card: title, creator name and avatar, mode badge, question count, seconds
// per question, upvotes, plays. Used on Explore and for suggestions (§8).
defineProps<{ quiz: QuizCardData }>();

const { getInitials } = useInitials();
</script>

<template>
    <Link
        :href="show(quiz.ulid)"
        class="flex h-full flex-col gap-3 rounded-xl border bg-card p-4 transition-colors hover:border-primary/50 hover:bg-accent/40"
        data-test="quiz-card"
    >
        <div class="flex items-start justify-between gap-2">
            <p class="line-clamp-2 font-semibold break-words">
                {{ quiz.title }}
            </p>
            <ModeBadge v-if="quiz.mode" :mode="quiz.mode" class="shrink-0" />
        </div>

        <div class="flex items-center gap-2 text-sm text-muted-foreground">
            <Avatar class="size-5 overflow-hidden rounded-full">
                <AvatarImage
                    v-if="quiz.creator.avatar_url"
                    :src="quiz.creator.avatar_url"
                    :alt="quiz.creator.name"
                    referrerpolicy="no-referrer"
                />
                <AvatarFallback class="text-[9px]">{{
                    getInitials(quiz.creator.name)
                }}</AvatarFallback>
            </Avatar>
            <span class="truncate">{{ quiz.creator.name }}</span>
        </div>

        <div
            class="mt-auto flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground"
        >
            <span
                >{{ quiz.question_count }}
                {{ quiz.question_count === 1 ? 'question' : 'questions' }}</span
            >
            <span v-if="quiz.seconds_per_question"
                >{{ quiz.seconds_per_question }} s each</span
            >
            <span class="flex items-center gap-1" aria-label="Upvotes"
                ><ThumbsUp class="size-3" />{{ quiz.upvotes }}</span
            >
            <span class="flex items-center gap-1" aria-label="Plays"
                ><Play class="size-3" />{{ quiz.plays }}</span
            >
        </div>
    </Link>
</template>
