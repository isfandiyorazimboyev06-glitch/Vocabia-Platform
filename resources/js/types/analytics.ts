// Creator analytics (Analytics module, PRD §7 Studio stats page).

import type { QuizMode, QuizStatus } from './quizzes';

export type StatsQuiz = {
    id: number;
    ulid: string;
    title: string;
    status: QuizStatus;
    is_listed: boolean;
    mode: QuizMode | null;
    /** Casual results are client-reported (PRD §6). */
    self_reported: boolean;
};

export type StatsTotals = {
    runs: number;
    unique_players: number;
    pass_rate: number | null;
};

export type QuestionStats = {
    id: number;
    prompt: string;
    answers: number;
    correct_rate: number | null;
    most_picked_wrong: { text: string; picks: number } | null;
    average_ms: number | null;
    failures: { timeout: number; wrong_answer: number; focus_lost: number };
};

export type PlayerStats = {
    id: number;
    name: string;
    avatar_url: string | null;
    attempts: number;
    best: number;
    first_passed_at: string | null;
};

export type GuestStats = {
    attempts: number;
    best: number;
    first_passed_at: string | null;
};
