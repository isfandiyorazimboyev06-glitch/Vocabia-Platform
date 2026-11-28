import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useSounds } from '@/composables/useSounds';
import { canHash, sha256Hex, shuffled } from '@/lib/gameplay';
import { postJson } from '@/lib/http';
import type { JsonResult } from '@/lib/http';
import {
    answer as answerRoute,
    start as startRoute,
    submit as submitRoute,
} from '@/routes/runs';
import type {
    CasualLogEntry,
    CasualQuestion,
    CasualSubmitResponse,
    RunResult,
    StartResponse,
    StrictAnswerResponse,
    StrictQuestion,
} from '@/types';

// The play screen's run logic (PRD §6). Strict: the server decides; the client timer is
// for display only and pauses while "checking…". Casual: the client shuffles and checks
// answers against the salted hashes, then submits the whole log. Both: sudden death,
// a 3-2-1 countdown before the first question, focus loss while a question's timer
// runs fails the run.

export type PlayPhase =
    | 'idle'
    | 'countdown'
    | 'loading'
    | 'question'
    | 'checking'
    | 'submitting'
    | 'result'
    | 'error';

export type Outcome = 'passed' | 'failed' | 'unavailable';

export type ShownQuestion = {
    number: number;
    total: number;
    prompt: string;
    options: string[];
};

type CasualItem = {
    id: number;
    prompt: string;
    /** Options in display order. */
    options: string[];
    /** Display position → original option index. */
    order: number[];
    /** Original index whose hash matches answer_hash (-1 if none). */
    correctOriginal: number;
};

const BUSY: PlayPhase[] = [
    'countdown',
    'loading',
    'question',
    'checking',
    'submitting',
];

const wait = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms));

/** Anything unexpected (a malformed response, a thrown error) ends on the error screen. */
const UNEXPECTED = {
    ok: false as const,
    status: 0,
    message: 'Something went wrong. Check your connection and try again.',
    errors: [],
};

export function usePlayRun(options: {
    /** Read at every start, like the mode. */
    ulid: () => string;
    /** Read at every start: a creator may change a draft's mode between runs. */
    isStrict: () => boolean;
    onFinished?: (outcome: Outcome) => void;
}) {
    const phase = ref<PlayPhase>('idle');
    const countdown = ref(3);
    const question = ref<ShownQuestion | null>(null);
    const limitMs = ref(0);
    const timeLeftMs = ref(0);
    const picked = ref<number | null>(null);
    const result = ref<RunResult | null>(null);
    const outcome = ref<Outcome | null>(null);
    const isTestRun = ref(false);
    const error = ref<{ message: string; errors: string[] } | null>(null);

    const sounds = useSounds();

    // Bumped on every start / leave, so late responses and timers of an old run are
    // ignored.
    let generation = 0;
    let runId = '';
    let mode: 'strict' | 'casual' = 'strict';
    let timer: ReturnType<typeof setInterval> | undefined;
    let shownAt = 0;
    let loopPlaying = false;
    let casualItems: CasualItem[] = [];
    let casualIndex = 0;
    let casualLog: CasualLogEntry[] = [];

    const isBusy = () => BUSY.includes(phase.value);
    const elapsedMs = () => performance.now() - shownAt;

    function stopTimer(): void {
        if (timer !== undefined) {
            clearInterval(timer);
            timer = undefined;
        }
    }

    function stopSound(): void {
        sounds.stop('game-loop');
        loopPlaying = false;
    }

    function reset(): void {
        stopTimer();
        question.value = null;
        picked.value = null;
        result.value = null;
        outcome.value = null;
        error.value = null;
        isTestRun.value = false;
        casualItems = [];
        casualIndex = 0;
        casualLog = [];
    }

    async function runCountdown(gen: number): Promise<boolean> {
        phase.value = 'countdown';

        for (let n = 3; n >= 1; n--) {
            countdown.value = n;
            await wait(1000);

            if (gen !== generation) {
                return false;
            }
        }

        return true;
    }

    function showQuestion(next: ShownQuestion): void {
        question.value = next;
        picked.value = null;
        phase.value = 'question';

        if (!loopPlaying) {
            loopPlaying = true;
            sounds.play('game-loop');
        }

        const limit = limitMs.value;
        shownAt = performance.now();
        timeLeftMs.value = limit;
        stopTimer();
        timer = setInterval(() => {
            const left = limit - elapsedMs();
            timeLeftMs.value = Math.max(0, left);

            if (left <= 0) {
                timeUp();
            }
        }, 50);

        // PRD §6 focus loss: the tab is hidden while a question shows and its timer
        // runs. If the player left during the countdown or "checking…", the question
        // appears in a hidden tab and no visibilitychange will follow, so check now.
        if (document.visibilityState === 'hidden') {
            onVisibilityChange();
        }
    }

    function finish(runResult: RunResult, unavailable: boolean): void {
        stopTimer();
        stopSound();
        result.value = runResult;
        outcome.value = unavailable
            ? 'unavailable'
            : runResult.status === 'passed'
              ? 'passed'
              : 'failed';
        phase.value = 'result';

        if (outcome.value === 'passed') {
            sounds.play('win');
        } else if (outcome.value === 'failed') {
            sounds.play('fail');
        }

        options.onFinished?.(outcome.value);
    }

    function showError(
        failure: Extract<JsonResult<unknown>, { ok: false }>,
    ): void {
        stopTimer();
        stopSound();
        error.value = { message: failure.message, errors: failure.errors };
        phase.value = 'error';
    }

    // ---- Strict ---------------------------------------------------------------

    async function sendStrict(
        body:
            | { displayed_index: number }
            | { reason: 'timeout' | 'focus_lost' },
        keepalive = false,
    ): Promise<void> {
        const gen = generation;
        phase.value = 'checking';
        stopTimer();

        try {
            await answerStrict(gen, body, keepalive);
        } catch {
            if (gen === generation) {
                showError(UNEXPECTED);
            }
        }
    }

    async function answerStrict(
        gen: number,
        body:
            | { displayed_index: number }
            | { reason: 'timeout' | 'focus_lost' },
        keepalive: boolean,
    ): Promise<void> {
        const response = await postJson<StrictAnswerResponse>(
            answerRoute(runId).url,
            // Owner decision M3a #4: name the question, so a retry can't be scored
            // against the next one.
            { number: question.value?.number, ...body },
            { keepalive },
        );

        if (gen !== generation) {
            return;
        }

        if (!response.ok) {
            return showError(response);
        }

        const data = response.data;

        if ('question' in data) {
            showQuestion(data.question);
        } else {
            finish(data.result, data.verdict === 'unavailable');
        }
    }

    function startStrict(first: StrictQuestion): void {
        showQuestion(first);
    }

    // ---- Casual ---------------------------------------------------------------

    async function prepareCasual(
        salt: string,
        questions: CasualQuestion[],
    ): Promise<void> {
        // PRD §6: hashes are precomputed before play, so checking is instant.
        casualItems = await Promise.all(
            shuffled(questions).map(async (q) => {
                const order = shuffled([0, 1, 2, 3]);
                const hashes = await Promise.all(
                    q.options.map((text) =>
                        sha256Hex(`${salt}:${q.id}:${text}`),
                    ),
                );

                return {
                    id: q.id,
                    prompt: q.prompt,
                    options: order.map((original) => q.options[original]),
                    order,
                    correctOriginal: hashes.indexOf(q.answer_hash),
                };
            }),
        );
    }

    function showCasual(index: number): void {
        casualIndex = index;
        const item = casualItems[index];
        showQuestion({
            number: index + 1,
            total: casualItems.length,
            prompt: item.prompt,
            options: item.options,
        });
    }

    async function submitCasual(keepalive = false): Promise<void> {
        const gen = generation;
        stopTimer();
        phase.value = 'submitting';

        try {
            await sendCasualLog(gen, keepalive);
        } catch {
            if (gen === generation) {
                showError(UNEXPECTED);
            }
        }
    }

    async function sendCasualLog(
        gen: number,
        keepalive: boolean,
    ): Promise<void> {
        const response = await postJson<CasualSubmitResponse>(
            submitRoute(runId).url,
            { answers: casualLog },
            { keepalive },
        );

        if (gen !== generation) {
            return;
        }

        if (!response.ok) {
            return showError(response);
        }

        const data = response.data;
        finish(
            data.result,
            'verdict' in data && data.verdict === 'unavailable',
        );
    }

    function endCasual(reason: 'timeout' | 'focus_lost', ms: number): void {
        casualLog.push({
            question_id: casualItems[casualIndex].id,
            chosen_option_index: null,
            reason,
            // Q4: a casual timeout records the limit.
            time_ms: Math.min(Math.floor(ms), limitMs.value),
        });
        void submitCasual(reason === 'focus_lost');
    }

    // ---- Shared -----------------------------------------------------------------

    async function start(): Promise<void> {
        if (isBusy()) {
            return;
        }

        const gen = ++generation;
        reset();
        sounds.stopAll();
        // Still inside the click / Enter: lets iOS Safari play the sounds later.
        sounds.unlock();

        try {
            await startRun(gen, options.isStrict());
        } catch {
            if (gen === generation) {
                showError(UNEXPECTED);
            }
        }
    }

    async function startRun(gen: number, strict: boolean): Promise<void> {
        // Strict timing starts at POST …/runs, so its countdown runs first. Casual
        // loads and hashes first, then counts down.
        if (strict && !(await runCountdown(gen))) {
            return;
        }

        phase.value = 'loading';
        const response = await postJson<StartResponse>(
            startRoute(options.ulid()).url,
            {},
            {
                // StartRun's per-player lock: another start (another tab, a double
                // click) is still being set up.
                messages: {
                    409: 'This quiz is already starting in another tab or window. Try again in a moment.',
                },
            },
        );

        if (gen !== generation) {
            return;
        }

        if (!response.ok) {
            return showError(response);
        }

        const data = response.data;
        runId = data.run;
        mode = data.mode;
        isTestRun.value = data.is_test_run;
        limitMs.value = data.seconds_per_question * 1000;

        if (data.mode === 'strict') {
            return startStrict(data.question);
        }

        if (!canHash()) {
            return showError({
                ok: false,
                status: 0,
                message:
                    'This browser can’t check answers here. Open the site over HTTPS.',
                errors: [],
            });
        }

        await prepareCasual(data.salt, data.questions);

        if (gen !== generation || (!strict && !(await runCountdown(gen)))) {
            return;
        }

        showCasual(0);
    }

    /** The player picked the option at this displayed position. */
    function choose(displayed: number): void {
        if (phase.value !== 'question') {
            return;
        }

        if (mode === 'strict') {
            picked.value = displayed;
            void sendStrict({ displayed_index: displayed });

            return;
        }

        const ms = elapsedMs();
        stopTimer();

        if (ms >= limitMs.value) {
            return endCasual('timeout', ms);
        }

        const item = casualItems[casualIndex];
        const chosen = item.order[displayed];
        casualLog.push({
            question_id: item.id,
            chosen_option_index: chosen,
            time_ms: Math.floor(ms),
        });

        if (chosen !== item.correctOriginal) {
            picked.value = displayed;
            void submitCasual();
        } else if (casualIndex + 1 >= casualItems.length) {
            void submitCasual();
        } else {
            showCasual(casualIndex + 1);
        }
    }

    function timeUp(): void {
        if (phase.value !== 'question') {
            return;
        }

        stopTimer();

        if (mode === 'strict') {
            void sendStrict({ reason: 'timeout' });
        } else {
            endCasual('timeout', limitMs.value);
        }
    }

    /** PRD §6: only while a question is showing and its timer runs. */
    function onVisibilityChange(): void {
        if (
            document.visibilityState !== 'hidden' ||
            phase.value !== 'question'
        ) {
            return;
        }

        const ms = elapsedMs();
        stopTimer();

        if (mode === 'strict') {
            void sendStrict({ reason: 'focus_lost' }, true);
        } else {
            endCasual('focus_lost', ms);
        }
    }

    /** Leave the result / error screen (or a running run) and show the quiz again. */
    function backToQuiz(): void {
        generation++;
        reset();
        sounds.stopAll();
        loopPlaying = false;
        phase.value = 'idle';
    }

    onMounted(() =>
        document.addEventListener('visibilitychange', onVisibilityChange),
    );
    onBeforeUnmount(() => {
        generation++;
        stopTimer();
        sounds.stopAll();
        document.removeEventListener('visibilitychange', onVisibilityChange);
    });

    return {
        phase,
        countdown,
        question,
        limitMs,
        timeLeftMs,
        picked,
        result,
        outcome,
        isTestRun,
        error,
        isBusy,
        start,
        choose,
        backToQuiz,
    };
}
