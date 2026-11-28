// Explore and suggestions (Discovery module, PRD §7, §8; Q8).

import type { QuizMode } from './quizzes';

/** PRD §7 quiz card. */
export type QuizCardData = {
    ulid: string;
    title: string;
    mode: QuizMode | null;
    question_count: number;
    seconds_per_question: number | null;
    upvotes: number;
    plays: number;
    creator: { name: string; avatar_url: string | null };
};

export type ExploreSort = 'popular' | 'plays' | 'newest';

export type ExploreFilters = {
    sort: ExploreSort;
    mode: QuizMode | null;
    q: string;
};
