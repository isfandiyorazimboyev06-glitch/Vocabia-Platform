<script setup lang="ts">
// The four options in display order (PRD §6 controls). Desktop (fine pointer): WASD
// layout, W centred on top and A / S / D underneath, with key hints. Touch: a 2×2 grid
// without hints. No other labels (no 1–4, no A–D).
defineProps<{
    options: string[];
    picked: number | null;
    disabled: boolean;
    /** The picked option was wrong: highlight it red. */
    wrong: boolean;
}>();

const emit = defineEmits<{ choose: [index: number] }>();

const keys = ['W', 'A', 'S', 'D'];
const placement = [
    'pointer-fine:col-start-2 pointer-fine:row-start-1',
    'pointer-fine:col-start-1 pointer-fine:row-start-2',
    'pointer-fine:col-start-2 pointer-fine:row-start-2',
    'pointer-fine:col-start-3 pointer-fine:row-start-2',
];
</script>

<template>
    <div class="grid grid-cols-2 gap-3 pointer-fine:grid-cols-3">
        <button
            v-for="(text, index) in options"
            :key="index"
            type="button"
            :disabled="disabled"
            :data-test="`option-${index}`"
            :class="[
                placement[index],
                'relative flex min-h-20 items-center justify-center rounded-xl border-2 px-4 py-3 text-center text-base font-medium transition-colors disabled:cursor-default',
                picked === index && wrong
                    ? 'border-red-500 bg-red-50 text-red-700 dark:bg-red-950/60 dark:text-red-300'
                    : picked === index
                      ? 'border-primary bg-accent'
                      : 'border-border bg-card enabled:hover:border-primary/60 enabled:hover:bg-accent',
                disabled && picked !== index ? 'opacity-60' : '',
            ]"
            @click="emit('choose', index)"
        >
            <kbd
                class="absolute top-1.5 left-2 hidden rounded border px-1.5 font-mono text-xs text-muted-foreground pointer-fine:inline"
                >{{ keys[index] }}</kbd
            >
            <span class="break-words">{{ text }}</span>
        </button>
    </div>
</template>
