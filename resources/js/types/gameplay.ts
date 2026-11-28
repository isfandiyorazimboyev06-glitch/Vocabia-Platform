// Quiz page (Discovery) and play screen (Gameplay endpoints) data, PRD §6, §7.

import type { QuizMode, QuizStatus } from './quizzes';

export type QuizPageQuiz = {
    ulid: string;
    title: string;
    description: string | null;
    mode: QuizMode | null;
    status: QuizStatus;
    seconds_per_question: number | null;
    question_count: number;
    plays: number;
    upvotes: number;
    creator: { name: string; avatar_url: string | null };
};

export type GeneralStats = { pass_rate: number; average_reached: number };

export type YourStats = {
    attempts: number;
    best_reached: number;
    passed: boolean;
};

export type FailureReason = 'wrong_answer' | 'timeout' | 'focus_lost';

/** RunPresenter::result(): never contains the correct answer. */
export type RunResult = {
    status: 'passed' | 'failed' | 'abandoned' | 'in_progress';
    failure_reason: FailureReason | null;
    reached: number;
    total: number;
    attempt: number | null;
    best: number | null;
};

/** Strict: the current question only, options in this run's display order. */
export type StrictQuestion = {
    number: number;
    total: number;
    prompt: string;
    options: string[];
};

/** Casual: options in original order plus the salted answer hash. */
export type CasualQuestion = {
    id: number;
    prompt: string;
    options: string[];
    answer_hash: string;
};

type StartBase = {
    run: string;
    seconds_per_question: number;
    total: number;
    is_test_run: boolean;
};

export type StartResponse =
    | (StartBase & { mode: 'strict'; question: StrictQuestion })
    | (StartBase & {
          mode: 'casual';
          salt: string;
          questions: CasualQuestion[];
      });

export type StrictAnswerResponse =
    | { verdict: 'correct'; question: StrictQuestion }
    | { verdict: 'correct' | FailureReason | 'unavailable'; result: RunResult };

export type CasualSubmitResponse =
    | { result: RunResult }
    | { verdict: 'unavailable'; result: RunResult };

export type CasualLogEntry = {
    question_id: number;
    chosen_option_index: number | null;
    reason?: 'timeout' | 'focus_lost';
    time_ms: number;
};
