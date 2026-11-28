<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import SignInWithGoogleButton from '@/components/identity/SignInWithGoogleButton.vue';
import QuizCard from '@/components/discovery/QuizCard.vue';
import Pagination from '@/components/Pagination.vue';
import { home } from '@/routes';
import type {
    ExploreFilters,
    ExploreSort,
    Pagination as PaginationData,
    QuizCardData,
    QuizMode,
} from '@/types';

// GET /: Explore (PRD §7). Published, listed quizzes. Sorts: Popular (default), Most
// played, Newest. Search (top bar) in title and description. Mode filter. 24 per page,
// numbered pagination (Q8). The state lives in the URL.
const props = defineProps<{
    quizzes: QuizCardData[];
    pagination: PaginationData;
    filters: ExploreFilters;
}>();

const page = usePage();
const isGuest = computed(() => page.props.auth.user === null);

const sorts: { value: ExploreSort; label: string }[] = [
    { value: 'popular', label: 'Popular' },
    { value: 'plays', label: 'Most played' },
    { value: 'newest', label: 'Newest' },
];
const modes: { value: QuizMode | null; label: string }[] = [
    { value: null, label: 'All' },
    { value: 'strict', label: 'Strict' },
    { value: 'casual', label: 'Casual' },
];

/** The Explore URL for these filters (defaults left out), always from page 1. */
function exploreUrl(changes: Partial<ExploreFilters>, page = 1): string {
    const next = { ...props.filters, ...changes };
    const query: Record<string, string | number> = {};

    if (next.sort !== 'popular') {
        query.sort = next.sort;
    }

    if (next.mode) {
        query.mode = next.mode;
    }

    if (next.q) {
        query.q = next.q;
    }

    if (page > 1) {
        query.page = page;
    }

    return home({ query }).url;
}

function apply(changes: Partial<ExploreFilters>): void {
    router.get(exploreUrl(changes), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Explore" />
    <div class="mx-auto max-w-6xl space-y-5">
        <!-- Guests: what Vocabia is (ux-improvements #7). -->
        <section
            v-if="isGuest && !filters.q"
            class="flex flex-wrap items-center justify-between gap-4 rounded-xl border bg-muted/30 p-4"
            data-test="welcome"
        >
            <div class="space-y-1">
                <p class="font-semibold">
                    Learn words by playing quick quizzes.
                </p>
                <p class="text-sm text-muted-foreground">
                    Pick a quiz, beat the timer and don’t miss a single answer.
                    Play as a guest, or sign in to track your progress, vote and
                    create your own quizzes.
                </p>
            </div>
            <SignInWithGoogleButton />
        </section>

        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Explore</h1>
                <p
                    v-if="filters.q"
                    class="text-sm text-muted-foreground"
                    data-test="search-summary"
                >
                    {{ pagination.total }}
                    {{ pagination.total === 1 ? 'result' : 'results' }} for “{{
                        filters.q
                    }}” ·
                    <Link
                        :href="exploreUrl({ q: '' })"
                        class="underline underline-offset-2"
                        preserve-scroll
                        >Clear search</Link
                    >
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <div
                    class="inline-flex rounded-lg border p-0.5"
                    role="group"
                    aria-label="Sort"
                >
                    <button
                        v-for="sort in sorts"
                        :key="sort.value"
                        type="button"
                        :aria-pressed="filters.sort === sort.value"
                        :data-test="`sort-${sort.value}`"
                        :class="[
                            'rounded-md px-3 py-1 text-sm',
                            filters.sort === sort.value
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-accent',
                        ]"
                        @click="apply({ sort: sort.value })"
                    >
                        {{ sort.label }}
                    </button>
                </div>
                <div
                    class="inline-flex rounded-lg border p-0.5"
                    role="group"
                    aria-label="Mode"
                >
                    <button
                        v-for="mode in modes"
                        :key="mode.label"
                        type="button"
                        :aria-pressed="filters.mode === mode.value"
                        :data-test="`mode-filter-${mode.value ?? 'all'}`"
                        :class="[
                            'rounded-md px-3 py-1 text-sm',
                            filters.mode === mode.value
                                ? 'bg-primary text-primary-foreground'
                                : 'hover:bg-accent',
                        ]"
                        @click="apply({ mode: mode.value })"
                    >
                        {{ mode.label }}
                    </button>
                </div>
            </div>
        </div>

        <p
            v-if="quizzes.length === 0"
            class="py-12 text-center text-muted-foreground"
            data-test="explore-empty"
        >
            {{
                filters.q || filters.mode
                    ? 'No quizzes match. Try another search or filter.'
                    : 'No quizzes yet. Be the first to publish one!'
            }}
        </p>

        <ul
            v-else
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
        >
            <li v-for="quiz in quizzes" :key="quiz.ulid">
                <QuizCard :quiz="quiz" />
            </li>
        </ul>

        <Pagination
            :current-page="pagination.current_page"
            :last-page="pagination.last_page"
            :href="(page) => exploreUrl({}, page)"
        />
    </div>
</template>
