<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import QuizCard from '@/components/discovery/QuizCard.vue';
import QuizPlayer from '@/components/gameplay/QuizPlayer.vue';
import ModeBadge from '@/components/quizzes/ModeBadge.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Card, CardContent } from '@/components/ui/card';
import VoteButton from '@/components/voting/VoteButton.vue';
import { useInitials } from '@/composables/useInitials';
import type {
    Auth,
    GeneralStats,
    QuizCardData,
    QuizPageQuiz,
    VoteState,
    YourStats,
} from '@/types';

// GET /q/{ulid}: the quiz page and share link (PRD §7). The Start button, countdown
// and play screen are the QuizPlayer below; the upvote button is Voting's. Suggestions
// (PRD §8) sit below the player: hidden during play (owner decision M5 #4), shown again
// under the win / fail screen as a "what next" (owner decision M5 review #2).
const props = defineProps<{
    quiz: QuizPageQuiz;
    is_creator: boolean;
    vote: VoteState;
    general_stats: GeneralStats | null;
    your_stats: YourStats | null;
    suggestions: QuizCardData[];
}>();

const page = usePage<{ auth: Auth }>();
const signedIn = computed(() => page.props.auth.user !== null);
const { getInitials } = useInitials();

const playing = ref(false);
const showingResult = ref(false);

const plural = (count: number, word: string) =>
    `${count} ${count === 1 ? word : `${word}s`}`;
const percent = (share: number) => `${Math.round(share * 100)}%`;
const oneDecimal = (value: number) =>
    value.toLocaleString('en', { maximumFractionDigits: 1 });

const total = computed(() => props.quiz.question_count);
</script>

<template>
    <Head :title="quiz.title" />

    <div class="mx-auto max-w-3xl space-y-6">
        <template v-if="!playing">
            <header class="space-y-3">
                <div class="flex flex-wrap items-center gap-2">
                    <ModeBadge v-if="quiz.mode" :mode="quiz.mode" />
                    <span
                        v-if="quiz.status !== 'published'"
                        class="text-sm text-muted-foreground"
                        data-test="status-note"
                    >
                        {{
                            quiz.status === 'draft'
                                ? 'Draft · test play'
                                : 'Unpublished · only you can see this'
                        }}
                    </span>
                </div>

                <h1 class="text-3xl font-bold break-words">{{ quiz.title }}</h1>

                <p
                    v-if="quiz.description"
                    class="whitespace-pre-line text-muted-foreground"
                >
                    {{ quiz.description }}
                </p>

                <div class="flex items-center gap-2 text-sm">
                    <Avatar class="size-6 overflow-hidden rounded-full">
                        <AvatarImage
                            v-if="quiz.creator.avatar_url"
                            :src="quiz.creator.avatar_url"
                            :alt="quiz.creator.name"
                            referrerpolicy="no-referrer"
                        />
                        <AvatarFallback class="text-[10px]">{{
                            getInitials(quiz.creator.name)
                        }}</AvatarFallback>
                    </Avatar>
                    <span data-test="creator">{{ quiz.creator.name }}</span>
                </div>

                <p class="text-sm text-muted-foreground" data-test="facts">
                    {{ plural(quiz.question_count, 'question') }}
                    <template v-if="quiz.seconds_per_question">
                        · {{ quiz.seconds_per_question }} s per question
                    </template>
                    · {{ plural(quiz.plays, 'play') }}
                </p>

                <VoteButton
                    v-if="quiz.status !== 'draft'"
                    :ulid="quiz.ulid"
                    :count="quiz.upvotes"
                    :vote="vote"
                />

                <p
                    v-if="quiz.status === 'draft' && is_creator"
                    class="rounded-lg border border-dashed p-3 text-sm text-muted-foreground"
                >
                    Test play: runs of a draft aren’t counted anywhere and are
                    cleared when you change its questions, timer or mode.
                </p>
            </header>

            <div class="grid gap-4 sm:grid-cols-2">
                <Card>
                    <CardContent class="space-y-1">
                        <p class="text-sm font-medium">General stats</p>
                        <template v-if="general_stats">
                            <p data-test="pass-rate">
                                Pass rate:
                                {{ percent(general_stats.pass_rate) }}
                            </p>
                            <p data-test="average-reached">
                                Average reached:
                                {{ oneDecimal(general_stats.average_reached) }}
                                / {{ total }}
                            </p>
                        </template>
                        <p
                            v-else
                            class="text-sm text-muted-foreground"
                            data-test="not-enough-plays"
                        >
                            Not enough plays yet
                        </p>
                    </CardContent>
                </Card>

                <Card v-if="signedIn">
                    <CardContent class="space-y-1">
                        <p class="text-sm font-medium">Your stats</p>
                        <template v-if="your_stats">
                            <p>
                                {{ plural(your_stats.attempts, 'attempt') }}
                            </p>
                            <p>
                                Best: {{ your_stats.best_reached }} /
                                {{ total }}
                            </p>
                            <p>
                                {{
                                    your_stats.passed
                                        ? 'Passed ✓'
                                        : 'Not passed yet'
                                }}
                            </p>
                        </template>
                        <p v-else class="text-sm text-muted-foreground">
                            You haven’t played this quiz yet.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </template>

        <h1 v-else class="truncate text-lg font-semibold">{{ quiz.title }}</h1>

        <QuizPlayer
            :quiz="quiz"
            @update:playing="playing = $event"
            @update:showing-result="showingResult = $event"
        />

        <section
            v-if="(!playing || showingResult) && suggestions.length"
            class="space-y-3 pt-4"
            data-test="suggestions"
        >
            <h2 class="text-lg font-semibold">You might also like</h2>
            <ul class="grid gap-3 sm:grid-cols-2">
                <li v-for="suggestion in suggestions" :key="suggestion.ulid">
                    <QuizCard :quiz="suggestion" />
                </li>
            </ul>
        </section>
    </div>
</template>
