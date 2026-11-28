<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';

const name = usePage().props.name;
</script>

<template>
    <span class="flex items-center gap-2">
        <!-- Same drawing as public/favicon.svg (two flashcards with a V). -->
        <svg
            viewBox="0 0 64 64"
            class="size-7 shrink-0 fill-green-600 dark:fill-green-500"
            aria-hidden="true"
        >
            <g transform="translate(-2 2)">
                <rect
                    opacity="0.4"
                    x="18"
                    y="4"
                    width="40"
                    height="50"
                    rx="9"
                    transform="rotate(12 38 29)"
                />
                <rect x="6" y="10" width="40" height="50" rx="9" />
                <path
                    d="M17 25 L26 45 L35 25"
                    fill="none"
                    stroke="#fff"
                    stroke-width="6.5"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />
            </g>
        </svg>
        <span class="text-lg font-semibold tracking-tight">{{ name }}</span>
    </span>
</template>
