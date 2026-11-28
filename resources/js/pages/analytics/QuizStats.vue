<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
import ModeBadge from '@/components/quizzes/ModeBadge.vue';
import StatusBadge from '@/components/quizzes/StatusBadge.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { useInitials } from '@/composables/useInitials';
import { show } from '@/routes/quizzes';
import { index as studioIndex } from '@/routes/studio';
import { stats } from '@/routes/studio/quizzes';
import type {
    GuestStats,
    Pagination as PaginationData,
    PlayerStats,
    QuestionStats,
    StatsQuiz,
    StatsTotals,
} from '@/types';

// GET /studio/quizzes/{quiz}/stats (PRD §7): totals, per question, per player (guests
// as one row). Counted runs only: finished, no test runs, not the creator's own (Q1, Q2).
// Casual quizzes are labelled "self-reported".
const props = defineProps<{
    quiz: StatsQuiz;
    totals: StatsTotals;
    questions: QuestionStats[];
    players: PlayerStats[];
    players_pagination: PaginationData;
    guests: GuestStats | null;
}>();

const { getInitials } = useInitials();
const total = props.questions.length;

const percent = (share: number | null) =>
    share === null ? '–' : `${Math.round(share * 100)}%`;
const seconds = (ms: number | null) =>
    ms === null
        ? '–'
        : `${(ms / 1000).toLocaleString('en', { maximumFractionDigits: 1 })} s`;
const date = (iso: string | null) =>
    iso === null
        ? '–'
        : new Date(iso).toLocaleDateString('en', {
              day: 'numeric',
              month: 'short',
              year: 'numeric',
          });
const failed = (q: QuestionStats) =>
    q.failures.timeout + q.failures.wrong_answer + q.failures.focus_lost;
const share = (part: number, whole: number) =>
    whole > 0 ? `${(part / whole) * 100}%` : '0%';
const playersHref = (page: number) =>
    stats(props.quiz.id, { query: page > 1 ? { players: page } : {} }).url;
</script>

<template>
    <Head :title="`Stats · ${quiz.title}`" />
    <div class="mx-auto max-w-5xl space-y-6">
        <div class="space-y-2">
            <Link
                :href="studioIndex()"
                class="text-sm text-muted-foreground hover:underline"
                >← Creator Studio</Link
            >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <Heading :title="quiz.title" description="Quiz stats" />
                <Link
                    :href="show(quiz.ulid)"
                    class="text-sm font-medium hover:underline"
                    >Open quiz page</Link
                >
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <StatusBadge :status="quiz.status" :listed="quiz.is_listed" />
                <ModeBadge v-if="quiz.mode" :mode="quiz.mode" />
                <Badge
                    v-if="quiz.self_reported"
                    variant="outline"
                    data-test="self-reported"
                    >Self-reported</Badge
                >
            </div>
            <p v-if="quiz.self_reported" class="text-sm text-muted-foreground">
                Casual mode: answers are checked on the server, but times and
                timeouts are reported by the player's browser.
            </p>
        </div>

        <!-- Totals -->
        <div class="grid grid-cols-3 gap-2 sm:gap-4" data-test="totals">
            <Card class="py-3 sm:py-6">
                <CardContent class="px-3 sm:px-6">
                    <p class="text-xs text-muted-foreground sm:text-sm">Runs</p>
                    <p class="text-xl font-bold tabular-nums sm:text-2xl">
                        {{ totals.runs }}
                    </p>
                </CardContent>
            </Card>
            <Card class="py-3 sm:py-6">
                <CardContent class="px-3 sm:px-6">
                    <p class="text-xs text-muted-foreground sm:text-sm">
                        Unique players
                    </p>
                    <p class="text-xl font-bold tabular-nums sm:text-2xl">
                        {{ totals.unique_players }}
                    </p>
                </CardContent>
            </Card>
            <Card class="py-3 sm:py-6">
                <CardContent class="px-3 sm:px-6">
                    <p class="text-xs text-muted-foreground sm:text-sm">
                        Pass rate
                    </p>
                    <p class="text-xl font-bold tabular-nums sm:text-2xl">
                        {{ percent(totals.pass_rate) }}
                    </p>
                </CardContent>
            </Card>
        </div>
        <p class="text-xs text-muted-foreground">
            Finished runs only. Your own runs and draft test runs aren't
            counted.
        </p>

        <!-- Per question -->
        <section class="space-y-3">
            <h2 class="text-lg font-semibold">Per question</h2>
            <ol class="space-y-3">
                <li
                    v-for="(question, index) in questions"
                    :key="question.id"
                    data-test="question-stats"
                >
                    <Card>
                        <CardContent class="space-y-3">
                            <p class="font-medium break-words">
                                {{ index + 1 }}. {{ question.prompt }}
                            </p>
                            <p
                                v-if="question.answers === 0"
                                class="text-sm text-muted-foreground"
                            >
                                Not reached yet.
                            </p>
                            <template v-else>
                                <div class="grid gap-3 text-sm sm:grid-cols-3">
                                    <div>
                                        <p class="text-muted-foreground">
                                            Correct
                                        </p>
                                        <p class="font-semibold">
                                            {{ percent(question.correct_rate) }}
                                            <span
                                                class="font-normal text-muted-foreground"
                                                >of {{ question.answers }}</span
                                            >
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-muted-foreground">
                                            Most-picked wrong option
                                        </p>
                                        <p class="font-semibold break-words">
                                            <template
                                                v-if="
                                                    question.most_picked_wrong
                                                "
                                                >{{
                                                    question.most_picked_wrong
                                                        .text
                                                }}
                                                <span
                                                    class="font-normal text-muted-foreground"
                                                    >×{{
                                                        question
                                                            .most_picked_wrong
                                                            .picks
                                                    }}</span
                                                ></template
                                            >
                                            <template v-else>–</template>
                                        </p>
                                    </div>
                                    <div>
                                        <p class="text-muted-foreground">
                                            Average answer time
                                        </p>
                                        <p class="font-semibold">
                                            {{ seconds(question.average_ms) }}
                                        </p>
                                    </div>
                                </div>
                                <div
                                    v-if="failed(question) > 0"
                                    class="space-y-1"
                                >
                                    <div
                                        class="flex h-2 overflow-hidden rounded-full bg-muted"
                                        aria-hidden="true"
                                    >
                                        <div
                                            class="bg-red-500"
                                            :style="{
                                                width: share(
                                                    question.failures
                                                        .wrong_answer,
                                                    failed(question),
                                                ),
                                            }"
                                        />
                                        <div
                                            class="bg-amber-500"
                                            :style="{
                                                width: share(
                                                    question.failures.timeout,
                                                    failed(question),
                                                ),
                                            }"
                                        />
                                        <div
                                            class="bg-slate-500"
                                            :style="{
                                                width: share(
                                                    question.failures
                                                        .focus_lost,
                                                    failed(question),
                                                ),
                                            }"
                                        />
                                    </div>
                                    <p
                                        class="flex flex-wrap gap-x-4 text-xs text-muted-foreground"
                                        data-test="failure-split"
                                    >
                                        <span
                                            ><span class="text-red-500">■</span>
                                            Wrong
                                            {{
                                                question.failures.wrong_answer
                                            }}</span
                                        >
                                        <span
                                            ><span class="text-amber-500"
                                                >■</span
                                            >
                                            Timeout
                                            {{
                                                question.failures.timeout
                                            }}</span
                                        >
                                        <span
                                            ><span class="text-slate-500"
                                                >■</span
                                            >
                                            Focus lost
                                            {{
                                                question.failures.focus_lost
                                            }}</span
                                        >
                                    </p>
                                </div>
                            </template>
                        </CardContent>
                    </Card>
                </li>
            </ol>
        </section>

        <!-- Per player -->
        <section class="space-y-3">
            <h2 class="text-lg font-semibold">Per player</h2>
            <p
                v-if="players.length === 0 && !guests"
                class="text-sm text-muted-foreground"
            >
                Nobody has finished a run yet.
            </p>
            <div v-else class="overflow-x-auto rounded-xl border">
                <table class="w-full text-sm" data-test="players">
                    <thead class="bg-muted/50 text-left text-muted-foreground">
                        <tr>
                            <th class="px-4 py-2 font-medium">Player</th>
                            <th class="px-4 py-2 font-medium">Attempts</th>
                            <th class="px-4 py-2 font-medium">Best</th>
                            <th class="px-4 py-2 font-medium">First passed</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="player in players"
                            :key="player.id"
                            class="border-t"
                        >
                            <td class="px-4 py-2">
                                <span class="flex items-center gap-2">
                                    <Avatar
                                        class="size-6 overflow-hidden rounded-full"
                                    >
                                        <AvatarImage
                                            v-if="player.avatar_url"
                                            :src="player.avatar_url"
                                            :alt="player.name"
                                            referrerpolicy="no-referrer"
                                        />
                                        <AvatarFallback class="text-[10px]">{{
                                            getInitials(player.name)
                                        }}</AvatarFallback>
                                    </Avatar>
                                    {{ player.name }}
                                </span>
                            </td>
                            <td class="px-4 py-2 tabular-nums">
                                {{ player.attempts }}
                            </td>
                            <td class="px-4 py-2 tabular-nums">
                                {{ player.best }}/{{ total }}
                            </td>
                            <td class="px-4 py-2">
                                {{ date(player.first_passed_at) }}
                            </td>
                        </tr>
                        <tr
                            v-if="guests"
                            class="border-t bg-muted/30"
                            data-test="guests-row"
                        >
                            <td class="px-4 py-2 font-medium">Guests</td>
                            <td class="px-4 py-2 tabular-nums">
                                {{ guests.attempts }}
                            </td>
                            <td class="px-4 py-2 tabular-nums">
                                {{ guests.best }}/{{ total }}
                            </td>
                            <td class="px-4 py-2">
                                {{ date(guests.first_passed_at) }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination
                :current-page="players_pagination.current_page"
                :last-page="players_pagination.last_page"
                :href="playersHref"
            />
        </section>
    </div>
</template>
