<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { home } from '@/routes';
import type { ExploreFilters } from '@/types';

// PRD §7 top bar search: searches go to Explore. Q8: on Explore, the current sort and
// mode filter are kept; from other pages the defaults apply (owner decision M5 #2).
/** Full width (the phone row) instead of the top bar's compact width. */
const props = defineProps<{ full?: boolean }>();

const page = usePage();
const onExplore = computed(() => page.component === 'discovery/Explore');
const filters = computed(() =>
    onExplore.value ? (page.props.filters as ExploreFilters) : null,
);

const text = ref(filters.value?.q ?? '');
watch(filters, (value) => (text.value = value?.q ?? ''));

function submit(): void {
    const query: Record<string, string> = {};
    const q = text.value.trim();

    if (filters.value?.sort && filters.value.sort !== 'popular') {
        query.sort = filters.value.sort;
    }

    if (filters.value?.mode) {
        query.mode = filters.value.mode;
    }

    if (q) {
        query.q = q;
    }

    router.get(home({ query }).url);
}
</script>

<template>
    <form
        role="search"
        :class="['relative w-full', props.full ? '' : 'max-w-xs']"
        @submit.prevent="submit"
    >
        <Search
            class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
        />
        <input
            v-model="text"
            type="search"
            name="q"
            maxlength="100"
            placeholder="Search quizzes"
            aria-label="Search quizzes"
            data-test="search"
            class="h-9 w-full rounded-md border bg-background pr-3 pl-8 text-sm outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
        />
    </form>
</template>
