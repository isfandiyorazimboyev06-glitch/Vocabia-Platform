<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { plays as playsRoute } from '@/routes';
import { show } from '@/routes/quizzes';
import type { Pagination as PaginationData, PlayEntry } from '@/types';

// GET /plays: My plays (PRD §7). Most recent first, 20 per page (Q8). Unpublished
// quizzes show as "Unavailable" without "Play again" (PRD §5); their creator sees
// "Unpublished" and can still play (owner decision M4 #1). "Play again" opens the quiz
// page (owner decision M4 #2).
defineProps<{ plays: PlayEntry[]; pagination: PaginationData }>();

const date = (iso: string) =>
    new Date(iso).toLocaleDateString('en', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });

const pageHref = (page: number) =>
    playsRoute({ query: page > 1 ? { page } : {} }).url;
</script>

<template>
    <Head title="My plays" />
    <div class="mx-auto max-w-4xl space-y-4">
        <Heading title="My plays" description="Every quiz you’ve played" />

        <p v-if="pagination.total === 0" class="text-muted-foreground">
            You haven’t played any quizzes yet.
        </p>

        <ul class="space-y-3">
            <li v-for="play in plays" :key="play.ulid" data-test="play">
                <Card>
                    <CardContent
                        class="flex flex-wrap items-center justify-between gap-3"
                    >
                        <div class="min-w-0 space-y-1">
                            <p class="truncate font-medium">{{ play.title }}</p>
                            <div
                                class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground"
                            >
                                <Badge
                                    :variant="
                                        play.passed ? 'default' : 'secondary'
                                    "
                                    data-test="play-status"
                                >
                                    {{ play.passed ? 'Passed ✓' : 'Attempted' }}
                                </Badge>
                                <span
                                    >{{ play.attempts }}
                                    {{
                                        play.attempts === 1
                                            ? 'attempt'
                                            : 'attempts'
                                    }}</span
                                >
                                <span
                                    >Best: {{ play.best_reached }}/{{
                                        play.question_count
                                    }}</span
                                >
                                <span v-if="play.first_passed_at"
                                    >First passed
                                    {{ date(play.first_passed_at) }}</span
                                >
                            </div>
                        </div>

                        <span
                            v-if="play.availability === 'unavailable'"
                            class="text-sm text-muted-foreground"
                            data-test="unavailable"
                            >Unavailable</span
                        >
                        <div v-else class="flex items-center gap-3">
                            <span
                                v-if="play.availability === 'unpublished'"
                                class="text-sm text-muted-foreground"
                                >Unpublished</span
                            >
                            <Button
                                :as-child="true"
                                size="sm"
                                variant="outline"
                            >
                                <Link :href="show(play.ulid)">Play again</Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </li>
        </ul>

        <Pagination
            :current-page="pagination.current_page"
            :last-page="pagination.last_page"
            :href="pageHref"
        />
    </div>
</template>
