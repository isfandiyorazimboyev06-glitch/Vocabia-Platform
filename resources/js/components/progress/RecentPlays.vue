<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { plays } from '@/routes';
import { show } from '@/routes/quizzes';
import type { RecentPlay } from '@/types';

// PRD §7 layout: the 5 most recently attempted quizzes and "Show all" (My plays).
// Owner decision M4 #3: title + ✓ when passed; "Unavailable" for unpublished quizzes
// ("Unpublished" for their creator, who can still play them, as in My plays).
defineProps<{ items: RecentPlay[] }>();
</script>

<template>
    <nav aria-label="Recent plays" class="space-y-2" data-test="recent-plays">
        <p class="px-2 text-xs font-medium text-muted-foreground uppercase">
            Recent plays
        </p>
        <p v-if="items.length === 0" class="px-2 text-sm text-muted-foreground">
            Quizzes you play will show up here.
        </p>
        <ul v-else class="space-y-0.5">
            <li v-for="item in items" :key="item.ulid">
                <span
                    v-if="item.availability === 'unavailable'"
                    class="flex items-center justify-between gap-2 rounded-md px-2 py-1.5 text-sm text-muted-foreground"
                >
                    <span class="truncate">{{ item.title }}</span>
                    <span class="shrink-0 text-xs">Unavailable</span>
                </span>
                <Link
                    v-else
                    :href="show(item.ulid)"
                    class="flex items-center justify-between gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-accent"
                >
                    <span class="truncate">{{ item.title }}</span>
                    <span
                        v-if="item.availability === 'unpublished'"
                        class="shrink-0 text-xs text-muted-foreground"
                        >Unpublished</span
                    >
                    <span
                        v-else-if="item.passed"
                        class="shrink-0 text-green-600 dark:text-green-400"
                        aria-label="Passed"
                        >✓</span
                    >
                </Link>
            </li>
        </ul>
        <Link
            :href="plays()"
            class="block px-2 text-sm font-medium text-primary hover:underline"
            >Show all</Link
        >
    </nav>
</template>
