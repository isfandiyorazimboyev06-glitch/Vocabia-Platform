<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { Volume2, VolumeX } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import HowToPlay from '@/components/gameplay/HowToPlay.vue';
import OptionGrid from '@/components/gameplay/OptionGrid.vue';
import ModeBadge from '@/components/quizzes/ModeBadge.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { usePlayRun } from '@/composables/usePlayRun';
import { useSounds } from '@/composables/useSounds';
import { home } from '@/routes';
import type { QuizPageQuiz } from '@/types';

// The play screen (PRD §6): countdown, questions, result screens, controls and sound.
// It runs on the quiz page; the page hides its details while `playing` is true.
const props = defineProps<{ quiz: QuizPageQuiz }>();
const emit = defineEmits<{
    'update:playing': [playing: boolean];
    /** A run has ended and its result is on screen. */
    'update:showingResult': [showing: boolean];
}>();

const run = usePlayRun({
    ulid: () => props.quiz.ulid,
    isStrict: () => props.quiz.mode === 'strict',
    // Refresh plays and stats on the page behind the result screen. Not when the quiz
    // was unpublished: the page is no longer available to this player.
    onFinished: (outcome) => {
        if (outcome !== 'unavailable') {
            router.reload({
                only: ['quiz', 'general_stats', 'your_stats', 'recent_plays'],
            });
        }
    },
});
const {
    phase,
    countdown,
    question,
    limitMs,
    timeLeftMs,
    picked,
    result,
    outcome,
} = run;
const { muted, setMuted } = useSounds();

const playing = computed(() => phase.value !== 'idle');
watch(playing, (value) => emit('update:playing', value));
// Only the win / fail screens (owner decision M5 review #2), not "no longer available".
watch(
    () => phase.value === 'result' && outcome.value !== 'unavailable',
    (value) => emit('update:showingResult', value),
);

const showsQuestion = computed(
    () =>
        question.value !== null &&
        (['question', 'checking', 'submitting'].includes(phase.value) ||
            (phase.value === 'result' &&
                result.value?.failure_reason === 'wrong_answer')),
);
const secondsLeft = computed(() => Math.ceil(timeLeftMs.value / 1000));
const timerShare = computed(() =>
    limitMs.value > 0 ? timeLeftMs.value / limitMs.value : 0,
);
const failureLabel = computed(() => {
    switch (result.value?.failure_reason) {
        case 'timeout':
            return 'Time’s up';
        case 'focus_lost':
            return 'Tab left';
        default:
            return 'Wrong answer';
    }
});

// PRD §6 controls: hotkeys only where the WASD layout is shown (same media query as
// the `pointer-fine` CSS variant). Enter starts or retries; W/A/S/D pick an option by
// physical key position, whatever the keyboard layout.
const finePointer = ref(false);
let pointerQuery: MediaQueryList | null = null;
const onPointerChange = (event: MediaQueryListEvent) =>
    (finePointer.value = event.matches);

const optionKeys = ['KeyW', 'KeyA', 'KeyS', 'KeyD'];

function onKeydown(event: KeyboardEvent): void {
    if (
        !finePointer.value ||
        event.repeat ||
        event.ctrlKey ||
        event.metaKey ||
        event.altKey
    ) {
        return;
    }

    const target = event.target as HTMLElement | null;

    if (target?.closest('input, textarea, select, [contenteditable="true"]')) {
        return;
    }

    if (event.key === 'Enter') {
        // A focused button or link handles Enter itself.
        if (target?.closest('button, a')) {
            return;
        }

        if (
            phase.value === 'idle' ||
            phase.value === 'error' ||
            (phase.value === 'result' && outcome.value !== 'unavailable')
        ) {
            event.preventDefault();
            void run.start();
        }

        return;
    }

    const index = optionKeys.indexOf(event.code);

    if (index !== -1 && phase.value === 'question') {
        event.preventDefault();
        run.choose(index);
    }
}

onMounted(() => {
    pointerQuery = window.matchMedia('(hover: hover) and (pointer: fine)');
    finePointer.value = pointerQuery.matches;
    pointerQuery.addEventListener('change', onPointerChange);
    window.addEventListener('keydown', onKeydown);
});

// The confetti canvas belongs to the whole document: clear it when leaving the page.
let resetConfetti: (() => void) | null = null;

onBeforeUnmount(() => {
    pointerQuery?.removeEventListener('change', onPointerChange);
    window.removeEventListener('keydown', onKeydown);
    resetConfetti?.();
});

// PRD §6 win screen: confetti (skipped for prefers-reduced-motion).
watch(outcome, async (value) => {
    if (value !== 'passed') {
        return;
    }

    // Confetti is decoration: if its chunk can't load (e.g. after a deploy), skip it.
    const module = await import('canvas-confetti').catch(() => null);

    if (module === null) {
        return;
    }

    const confetti = module.default;
    resetConfetti = () => confetti.reset();
    void confetti({
        particleCount: 160,
        spread: 80,
        origin: { y: 0.6 },
        disableForReducedMotion: true,
    });
});
</script>

<template>
    <section class="space-y-5" data-test="player" :data-phase="phase">
        <div
            v-if="playing"
            class="flex items-center justify-between gap-3 text-sm text-muted-foreground"
        >
            <div class="flex items-center gap-2">
                <ModeBadge v-if="quiz.mode" :mode="quiz.mode" />
                <span v-if="question && showsQuestion" data-test="progress"
                    >Question {{ question.number }} / {{ question.total }}</span
                >
            </div>
            <Button
                variant="ghost"
                size="icon"
                :aria-label="muted ? 'Unmute sound' : 'Mute sound'"
                :aria-pressed="muted"
                data-test="mute"
                @click="setMuted(!muted)"
            >
                <VolumeX v-if="muted" class="size-5" />
                <Volume2 v-else class="size-5" />
            </Button>
        </div>

        <!-- Start -->
        <div v-if="phase === 'idle'" class="flex flex-col items-center gap-4">
            <HowToPlay :mode="quiz.mode" :seconds="quiz.seconds_per_question" />
            <Button
                size="lg"
                class="h-14 w-full max-w-xs text-lg"
                data-test="start"
                @click="run.start()"
            >
                Start
            </Button>
            <p class="hidden text-xs text-muted-foreground pointer-fine:block">
                or press Enter
            </p>
        </div>

        <!-- 3-2-1 -->
        <div
            v-else-if="phase === 'countdown'"
            class="flex h-48 items-center justify-center"
            aria-live="assertive"
        >
            <span
                :key="countdown"
                class="animate-in text-8xl font-bold tabular-nums duration-300 zoom-in-50 fade-in"
                data-test="countdown"
                >{{ countdown }}</span
            >
        </div>

        <div
            v-else-if="phase === 'loading'"
            class="flex h-48 items-center justify-center gap-2 text-muted-foreground"
        >
            <Spinner class="size-5" /> Getting ready…
        </div>

        <!-- Question (also kept on the fail screen to show the red pick) -->
        <div v-if="showsQuestion && question" class="space-y-5">
            <div class="space-y-1.5">
                <div class="h-2 overflow-hidden rounded-full bg-muted">
                    <div
                        class="h-full rounded-full bg-primary transition-[width] duration-75 ease-linear"
                        :class="{ 'bg-red-500': timerShare <= 0.25 }"
                        :style="{ width: `${timerShare * 100}%` }"
                    />
                </div>
                <div
                    class="flex h-5 items-center justify-between text-sm text-muted-foreground"
                >
                    <span
                        v-if="phase === 'checking'"
                        class="flex items-center gap-1.5"
                        data-test="checking"
                        ><Spinner class="size-3.5" /> checking…</span
                    >
                    <span
                        v-else-if="phase === 'submitting'"
                        class="flex items-center gap-1.5"
                        ><Spinner class="size-3.5" /> saving…</span
                    >
                    <span v-else />
                    <span
                        v-if="phase !== 'result'"
                        class="tabular-nums"
                        data-test="seconds-left"
                        >{{ secondsLeft }}s</span
                    >
                </div>
            </div>

            <h2
                class="text-center text-2xl font-semibold break-words"
                data-test="prompt"
            >
                {{ question.prompt }}
            </h2>

            <OptionGrid
                :options="question.options"
                :picked="picked"
                :disabled="phase !== 'question'"
                :wrong="phase === 'result' && outcome === 'failed'"
                @choose="run.choose"
            />
        </div>

        <!-- Result screens -->
        <div
            v-if="phase === 'result' && result"
            class="space-y-4 rounded-xl border bg-card p-6 text-center"
            data-test="result"
            :data-outcome="outcome"
        >
            <template v-if="outcome === 'unavailable'">
                <p class="text-lg font-semibold">
                    This quiz is no longer available.
                </p>
                <Button :as-child="true" variant="outline">
                    <Link :href="home()">Back to Explore</Link>
                </Button>
            </template>

            <template v-else>
                <template v-if="outcome === 'passed'">
                    <p class="text-3xl font-bold">
                        Perfect! {{ result.total }}/{{ result.total }}
                    </p>
                    <p
                        v-if="result.attempt !== null"
                        class="text-muted-foreground"
                    >
                        Attempt #{{ result.attempt }}
                    </p>
                </template>
                <template v-else>
                    <p
                        class="text-2xl font-bold text-red-600 dark:text-red-400"
                        data-test="failure"
                    >
                        {{ failureLabel }}
                    </p>
                    <p class="text-lg">
                        Reached {{ result.reached }}/{{ result.total }}
                    </p>
                    <p
                        v-if="result.attempt !== null"
                        class="text-muted-foreground"
                    >
                        Attempt #{{ result.attempt }} · Best:
                        {{ result.best }}/{{ result.total }}
                    </p>
                </template>

                <p
                    v-if="run.isTestRun.value"
                    class="text-sm text-muted-foreground"
                >
                    Test play: not counted in any stats.
                </p>

                <div class="flex flex-wrap justify-center gap-2">
                    <Button data-test="retry" @click="run.start()"
                        >Retry</Button
                    >
                    <Button variant="outline" @click="run.backToQuiz()">
                        Back to the quiz
                    </Button>
                </div>
                <p
                    class="hidden text-xs text-muted-foreground pointer-fine:block"
                >
                    Press Enter to retry
                </p>
            </template>
        </div>

        <!-- Errors (rate limit, incomplete draft, expired session…) -->
        <div
            v-if="phase === 'error' && run.error.value"
            class="space-y-4 rounded-xl border border-red-300 bg-card p-6 dark:border-red-900"
            data-test="error"
            role="alert"
        >
            <p class="font-medium">{{ run.error.value.message }}</p>
            <ul
                v-if="run.error.value.errors.length"
                class="list-disc space-y-1 pl-5 text-sm text-muted-foreground"
            >
                <li v-for="message in run.error.value.errors" :key="message">
                    {{ message }}
                </li>
            </ul>
            <div class="flex flex-wrap gap-2">
                <Button @click="run.start()">Try again</Button>
                <Button variant="outline" @click="run.backToQuiz()">
                    Back to the quiz
                </Button>
            </div>
        </div>
    </section>
</template>
