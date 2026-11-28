<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

// Numbered pagination (Q8: not infinite scroll). Shows the first and last page, the
// current page with its neighbours, and "…" for gaps.
const props = defineProps<{
    currentPage: number;
    lastPage: number;
    href: (page: number) => string;
}>();

const items = computed<(number | '…')[]>(() => {
    const pages = new Set([
        1,
        props.lastPage,
        props.currentPage - 1,
        props.currentPage,
        props.currentPage + 1,
    ]);
    const sorted = [...pages]
        .filter((page) => page >= 1 && page <= props.lastPage)
        .sort((a, b) => a - b);

    return sorted.flatMap((page, index) =>
        index > 0 && page - sorted[index - 1] > 1
            ? ['…' as const, page]
            : [page],
    );
});
</script>

<template>
    <nav
        v-if="lastPage > 1"
        aria-label="Pagination"
        class="flex flex-wrap items-center justify-center gap-1"
    >
        <Link
            v-if="currentPage > 1"
            :href="href(currentPage - 1)"
            class="rounded-md px-3 py-1.5 text-sm hover:bg-accent"
            >Previous</Link
        >
        <template v-for="(item, index) in items" :key="index">
            <span v-if="item === '…'" class="px-2 text-muted-foreground"
                >…</span
            >
            <Link
                v-else
                :href="href(item)"
                :aria-current="item === currentPage ? 'page' : undefined"
                :class="[
                    'min-w-9 rounded-md px-3 py-1.5 text-center text-sm',
                    item === currentPage
                        ? 'bg-primary text-primary-foreground'
                        : 'hover:bg-accent',
                ]"
                >{{ item }}</Link
            >
        </template>
        <Link
            v-if="currentPage < lastPage"
            :href="href(currentPage + 1)"
            class="rounded-md px-3 py-1.5 text-sm hover:bg-accent"
            >Next</Link
        >
    </nav>
</template>
